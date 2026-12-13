package esl

import (
	"bufio"
	"context"
	"crypto/rand"
	"errors"
	"fmt"
	"net"
	"net/url"
	"strings"
	"sync"
	"time"
)

// ErrClosed is returned once FreeSWITCH has closed the connection.
var ErrClosed = errors.New("esl: connection closed")

// ErrHangup is returned by Execute when the channel hung up before the
// application completed.
var ErrHangup = errors.New("esl: channel hung up")

// Conn is one outbound event socket connection, which is one call.
//
// A reader goroutine owns the socket's read side: command replies go to
// the waiting command (commands are serialised), application completions
// go to the waiting Execute, and the call's bridge and hangup are recorded
// as state, so no consumer can stall the reader. Writes are serialised by
// the command mutex.
type Conn struct {
	conn    net.Conn
	reader  *bufio.Reader
	channel Headers

	commandMu sync.Mutex
	replies   chan Message

	done  chan struct{}
	err   error
	errMu sync.Mutex

	stateMu     sync.Mutex
	bridgedAt   time.Time
	hangupCause string

	hungUp     chan struct{}
	hangupOnce sync.Once

	waitersMu sync.Mutex
	waiters   map[string]chan Event
}

// Channel returns the channel data FreeSWITCH sent on connect (decoded).
func (c *Conn) Channel() Headers { return c.channel }

// BridgedAt returns when the channel was first bridged to another leg
// (the other party answered), or the zero time.
func (c *Conn) BridgedAt() time.Time {
	c.stateMu.Lock()
	defer c.stateMu.Unlock()
	return c.bridgedAt
}

// ResetBridge forgets a recorded bridge, before offering the call again.
func (c *Conn) ResetBridge() {
	c.stateMu.Lock()
	defer c.stateMu.Unlock()
	c.bridgedAt = time.Time{}
}

// HangupCause returns the channel's hangup cause once it has hung up.
func (c *Conn) HangupCause() string {
	c.stateMu.Lock()
	defer c.stateMu.Unlock()
	return c.hangupCause
}

// HungUp is closed when the channel hangs up.
func (c *Conn) HungUp() <-chan struct{} { return c.hungUp }

// Done is closed when the connection ends.
func (c *Conn) Done() <-chan struct{} { return c.done }

// Close closes the socket.
func (c *Conn) Close() error { return c.conn.Close() }

// establish performs the outbound handshake: connect (channel data),
// myevents (this channel's events only), linger (keep the socket until
// final events have been delivered after hangup).
func establish(ctx context.Context, conn net.Conn) (*Conn, error) {
	c := &Conn{
		conn:    conn,
		reader:  bufio.NewReaderSize(conn, 64<<10),
		replies: make(chan Message, 1),
		done:    make(chan struct{}),
		hungUp:  make(chan struct{}),
		waiters: map[string]chan Event{},
	}

	deadline, hasDeadline := ctx.Deadline()
	if hasDeadline {
		if err := conn.SetDeadline(deadline); err != nil {
			return nil, err
		}
	}
	if _, err := conn.Write([]byte("connect\n\n")); err != nil {
		return nil, err
	}
	reply, err := readMessage(c.reader)
	if err != nil {
		return nil, fmt.Errorf("esl: reading channel data: %w", err)
	}
	if reply.ContentType() != "command/reply" {
		return nil, fmt.Errorf("%w: unexpected %q on connect", ErrProtocol, reply.ContentType())
	}
	c.channel = Headers{}
	for name, value := range reply.Headers {
		decoded, err := url.PathUnescape(value)
		if err != nil {
			return nil, fmt.Errorf("%w: channel data header %q", ErrProtocol, name)
		}
		c.channel[name] = decoded
	}
	if c.channel.Get("Unique-ID") == "" {
		return nil, fmt.Errorf("%w: channel data without Unique-ID", ErrProtocol)
	}
	if hasDeadline {
		if err := conn.SetDeadline(time.Time{}); err != nil {
			return nil, err
		}
	}

	go c.readLoop()

	for _, command := range []string{"myevents", "linger"} {
		if _, err := c.command(ctx, command); err != nil {
			return nil, err
		}
	}
	return c, nil
}

func (c *Conn) readLoop() {
	defer close(c.done)
	defer c.markHungUp()
	for {
		msg, err := readMessage(c.reader)
		if err != nil {
			c.setErr(err)
			return
		}
		switch msg.ContentType() {
		case "command/reply", "api/response":
			select {
			case c.replies <- msg:
			default:
				c.setErr(fmt.Errorf("%w: reply without a pending command", ErrProtocol))
				_ = c.conn.Close()
				return
			}
		case "text/event-plain":
			event, err := parseEventPlain(msg.Body)
			if err != nil {
				c.setErr(err)
				_ = c.conn.Close()
				return
			}
			c.dispatch(event)
		case "text/disconnect-notice":
			// With linger, FreeSWITCH closes the socket after the final
			// events; keep reading until it does.
		default:
			// Other frames (log data) are not subscribed; ignore them.
		}
	}
}

func (c *Conn) dispatch(event Event) {
	switch event.Name() {
	case "CHANNEL_BRIDGE":
		c.stateMu.Lock()
		if c.bridgedAt.IsZero() {
			c.bridgedAt = time.Now()
		}
		c.stateMu.Unlock()
	case "CHANNEL_HANGUP", "CHANNEL_HANGUP_COMPLETE":
		c.stateMu.Lock()
		if c.hangupCause == "" {
			c.hangupCause = event.Headers.Get("Hangup-Cause")
		}
		c.stateMu.Unlock()
		c.markHungUp()
	case "CHANNEL_EXECUTE_COMPLETE":
		if id := event.Headers.Get("Application-UUID"); id != "" {
			c.waitersMu.Lock()
			waiter, ok := c.waiters[id]
			delete(c.waiters, id)
			c.waitersMu.Unlock()
			if ok {
				waiter <- event
			}
		}
	}
}

func (c *Conn) markHungUp() { c.hangupOnce.Do(func() { close(c.hungUp) }) }

func (c *Conn) setErr(err error) {
	c.errMu.Lock()
	defer c.errMu.Unlock()
	if c.err == nil {
		c.err = err
	}
}

// Err returns why the connection ended, once Done is closed.
func (c *Conn) Err() error {
	c.errMu.Lock()
	defer c.errMu.Unlock()
	return c.err
}

// command sends one command and waits for its reply.
func (c *Conn) command(ctx context.Context, text string) (Message, error) {
	c.commandMu.Lock()
	defer c.commandMu.Unlock()
	if _, err := c.conn.Write([]byte(text + "\n\n")); err != nil {
		return Message{}, err
	}
	select {
	case reply := <-c.replies:
		return checkReply(text, reply)
	case <-c.done:
		// The reader hands over a reply before it closes done, so a reply
		// that arrived just before the socket closed wins over ErrClosed
		// (select picks at random when both are ready).
		select {
		case reply := <-c.replies:
			return checkReply(text, reply)
		default:
			return Message{}, ErrClosed
		}
	case <-ctx.Done():
		return Message{}, ctx.Err()
	}
}

func checkReply(text string, reply Message) (Message, error) {
	if r := reply.Headers.Get("Reply-Text"); strings.HasPrefix(r, "-ERR") {
		return reply, fmt.Errorf("esl: %s: %s", strings.Fields(text)[0], r)
	}
	return reply, nil
}

// Execute runs a dialplan application on the channel and waits until it
// completes, returning the CHANNEL_EXECUTE_COMPLETE event. Arguments must
// not contain line breaks.
func (c *Conn) Execute(ctx context.Context, app, arg string) (Event, error) {
	if !validCommandText(app) || !validCommandText(arg) || app == "" {
		return Event{}, fmt.Errorf("esl: invalid application or argument")
	}
	id, err := newUUID()
	if err != nil {
		return Event{}, err
	}
	waiter := make(chan Event, 1)
	c.waitersMu.Lock()
	c.waiters[id] = waiter
	c.waitersMu.Unlock()
	defer func() {
		c.waitersMu.Lock()
		delete(c.waiters, id)
		c.waitersMu.Unlock()
	}()

	var b strings.Builder
	b.WriteString("sendmsg\ncall-command: execute\nexecute-app-name: ")
	b.WriteString(app)
	if arg != "" {
		b.WriteString("\nexecute-app-arg: ")
		b.WriteString(arg)
	}
	b.WriteString("\nevent-lock: true\nEvent-UUID: ")
	b.WriteString(id)
	if _, err := c.command(ctx, b.String()); err != nil {
		return Event{}, err
	}

	select {
	case event := <-waiter:
		return event, nil
	case <-c.done:
		return Event{}, ErrHangup
	case <-ctx.Done():
		return Event{}, ctx.Err()
	}
}

// Hangup ends the call with a Q.850 cause name such as NORMAL_CLEARING.
func (c *Conn) Hangup(ctx context.Context, cause string) error {
	if !validCommandText(cause) || cause == "" {
		return fmt.Errorf("esl: invalid hangup cause")
	}
	_, err := c.command(ctx, "sendmsg\ncall-command: hangup\nhangup-cause: "+cause)
	return err
}

// newUUID returns a random (version 4) UUID for correlating commands.
func newUUID() (string, error) {
	var b [16]byte
	if _, err := rand.Read(b[:]); err != nil {
		return "", err
	}
	b[6] = (b[6] & 0x0f) | 0x40
	b[8] = (b[8] & 0x3f) | 0x80
	return fmt.Sprintf("%x-%x-%x-%x-%x", b[0:4], b[4:6], b[6:8], b[8:10], b[10:16]), nil
}
