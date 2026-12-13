package esl

import (
	"bufio"
	"context"
	"errors"
	"fmt"
	"net"
	"net/url"
	"strings"
	"testing"
	"time"
)

// fakeSwitch plays FreeSWITCH's side of an outbound connection.
type fakeSwitch struct {
	t      *testing.T
	conn   net.Conn
	reader *bufio.Reader
}

func newPair(t *testing.T) (net.Conn, *fakeSwitch) {
	t.Helper()
	ours, theirs := net.Pipe()
	t.Cleanup(func() { _ = ours.Close(); _ = theirs.Close() })
	return ours, &fakeSwitch{t: t, conn: theirs, reader: bufio.NewReader(theirs)}
}

// readCommand returns the next command block (lines up to a blank line).
func (f *fakeSwitch) readCommand() []string {
	f.t.Helper()
	var lines []string
	for {
		line, err := f.reader.ReadString('\n')
		if err != nil {
			f.t.Errorf("fake switch read: %v", err)
			return lines
		}
		line = strings.TrimRight(line, "\n")
		if line == "" {
			if len(lines) == 0 {
				continue
			}
			return lines
		}
		lines = append(lines, line)
	}
}

func (f *fakeSwitch) write(s string) {
	f.t.Helper()
	if _, err := f.conn.Write([]byte(s)); err != nil {
		f.t.Errorf("fake switch write: %v", err)
	}
}

func (f *fakeSwitch) reply(text string) {
	f.write("Content-Type: command/reply\nReply-Text: " + text + "\n\n")
}

func (f *fakeSwitch) event(headers map[string]string) {
	var body strings.Builder
	for name, value := range headers {
		fmt.Fprintf(&body, "%s: %s\n", name, url.PathEscape(value))
	}
	body.WriteString("\n")
	f.write(fmt.Sprintf("Content-Type: text/event-plain\nContent-Length: %d\n\n%s", body.Len(), body.String()))
}

// handshake answers connect, myevents and linger.
func (f *fakeSwitch) handshake(channel map[string]string) {
	f.t.Helper()
	if got := f.readCommand(); len(got) != 1 || got[0] != "connect" {
		f.t.Errorf("first command = %q, want connect", got)
	}
	var b strings.Builder
	b.WriteString("Content-Type: command/reply\nReply-Text: +OK\n")
	for name, value := range channel {
		fmt.Fprintf(&b, "%s: %s\n", name, url.PathEscape(value))
	}
	b.WriteString("\n")
	f.write(b.String())
	for _, want := range []string{"myevents", "linger"} {
		if got := f.readCommand(); len(got) != 1 || got[0] != want {
			f.t.Errorf("command = %q, want %s", got, want)
		}
		f.reply("+OK")
	}
}

func establishWith(t *testing.T, channel map[string]string) (*Conn, *fakeSwitch) {
	t.Helper()
	ours, fs := newPair(t)
	result := make(chan *Conn, 1)
	errs := make(chan error, 1)
	go func() {
		ctx, cancel := context.WithTimeout(context.Background(), 2*time.Second)
		defer cancel()
		c, err := establish(ctx, ours)
		if err != nil {
			errs <- err
			return
		}
		result <- c
	}()
	fs.handshake(channel)
	select {
	case c := <-result:
		return c, fs
	case err := <-errs:
		t.Fatalf("establish: %v", err)
	case <-time.After(3 * time.Second):
		t.Fatal("establish timed out")
	}
	return nil, nil
}

func TestHandshakeDecodesChannelData(t *testing.T) {
	c, _ := establishWith(t, map[string]string{
		"Unique-ID":                         "4f8a0c2e-0000-4000-8000-000000000001",
		"Caller-Destination-Number":         "+441632960001",
		"variable_sip_h_X-Alotempo-Source":  "carrier",
		"Caller-Caller-ID-Name":             "Ayşe Yılmaz",
		"variable_sip_h_X-Alotempo-Carrier": "100",
	})
	ch := c.Channel()
	if got := ch.Get("Caller-Caller-ID-Name"); got != "Ayşe Yılmaz" {
		t.Errorf("decoded name = %q", got)
	}
	if got := ch.Get("Caller-Destination-Number"); got != "+441632960001" {
		t.Errorf("destination = %q", got)
	}
}

func TestHandshakeRequiresAChannelID(t *testing.T) {
	ours, fs := newPair(t)
	errs := make(chan error, 1)
	go func() {
		_, err := establish(context.Background(), ours)
		errs <- err
	}()
	fs.readCommand()
	fs.write("Content-Type: command/reply\nReply-Text: +OK\n\n")
	if err := <-errs; !errors.Is(err, ErrProtocol) {
		t.Fatalf("err = %v, want protocol error", err)
	}
}

func TestExecuteWaitsForItsOwnCompletion(t *testing.T) {
	c, fs := establishWith(t, map[string]string{"Unique-ID": "call-1"})

	done := make(chan Event, 1)
	go func() {
		event, err := c.Execute(context.Background(), "bridge", "sofia/edge/sip:agent@10.0.0.1:5060")
		if err != nil {
			t.Errorf("execute: %v", err)
		}
		done <- event
	}()

	lines := fs.readCommand()
	headers := map[string]string{}
	for _, line := range lines[1:] {
		name, value, _ := strings.Cut(line, ": ")
		headers[name] = value
	}
	if lines[0] != "sendmsg" || headers["execute-app-name"] != "bridge" || headers["event-lock"] != "true" {
		t.Fatalf("unexpected command %q", lines)
	}
	fs.reply("+OK")

	// Another application's completion and the bridge itself arrive first.
	fs.event(map[string]string{"Event-Name": "CHANNEL_EXECUTE_COMPLETE", "Application-UUID": "someone-else"})
	fs.event(map[string]string{"Event-Name": "CHANNEL_BRIDGE"})
	fs.event(map[string]string{
		"Event-Name":                        "CHANNEL_EXECUTE_COMPLETE",
		"Application-UUID":                  headers["Event-UUID"],
		"variable_originate_disposition":    "SUCCESS",
		"variable_last_bridge_hangup_cause": "NORMAL_CLEARING",
	})

	select {
	case event := <-done:
		if got := event.Variable("originate_disposition"); got != "SUCCESS" {
			t.Errorf("disposition = %q", got)
		}
	case <-time.After(2 * time.Second):
		t.Fatal("execute did not return")
	}
	if c.BridgedAt().IsZero() {
		t.Error("bridge not recorded")
	}
}

func TestExecuteRefusesCommandInjection(t *testing.T) {
	c, _ := establishWith(t, map[string]string{"Unique-ID": "call-2"})
	if _, err := c.Execute(context.Background(), "bridge", "x\n\nsendmsg\ncall-command: hangup"); err == nil {
		t.Fatal("argument with line breaks was accepted")
	}
	if err := c.Hangup(context.Background(), "NORMAL_CLEARING\nx: y"); err == nil {
		t.Fatal("hangup cause with line break was accepted")
	}
}

func TestHangupIsObserved(t *testing.T) {
	c, fs := establishWith(t, map[string]string{"Unique-ID": "call-3"})
	fs.event(map[string]string{"Event-Name": "CHANNEL_HANGUP", "Hangup-Cause": "ORIGINATOR_CANCEL"})
	select {
	case <-c.HungUp():
	case <-time.After(2 * time.Second):
		t.Fatal("hangup not observed")
	}
	if got := c.HangupCause(); got != "ORIGINATOR_CANCEL" {
		t.Errorf("cause = %q", got)
	}
}

func TestExecuteEndsWhenTheSocketCloses(t *testing.T) {
	c, fs := establishWith(t, map[string]string{"Unique-ID": "call-4"})
	errs := make(chan error, 1)
	go func() {
		_, err := c.Execute(context.Background(), "ring_ready", "")
		errs <- err
	}()
	fs.readCommand()
	fs.reply("+OK")
	_ = fs.conn.Close()
	select {
	case err := <-errs:
		if !errors.Is(err, ErrHangup) {
			t.Errorf("err = %v, want ErrHangup", err)
		}
	case <-time.After(2 * time.Second):
		t.Fatal("execute did not end")
	}
	<-c.Done()
}

func TestErrorReplyIsReturned(t *testing.T) {
	c, fs := establishWith(t, map[string]string{"Unique-ID": "call-5"})
	errs := make(chan error, 1)
	go func() { errs <- c.Hangup(context.Background(), "NORMAL_CLEARING") }()
	fs.readCommand()
	fs.reply("-ERR no such channel")
	if err := <-errs; err == nil || !strings.Contains(err.Error(), "-ERR") {
		t.Fatalf("err = %v", err)
	}
}

func TestOversizedFramesAreRejected(t *testing.T) {
	c, fs := establishWith(t, map[string]string{"Unique-ID": "call-6"})
	fs.write("Content-Type: text/event-plain\nContent-Length: 999999999\n\n")
	select {
	case <-c.Done():
		if !errors.Is(c.Err(), ErrProtocol) {
			t.Errorf("err = %v", c.Err())
		}
	case <-time.After(2 * time.Second):
		t.Fatal("connection not failed")
	}
}
