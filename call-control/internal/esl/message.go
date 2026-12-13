// Package esl implements the FreeSWITCH Event Socket protocol for outbound
// connections: FreeSWITCH connects to call control once per call
// (dialplan "socket ... async full") and call control drives the call.
//
// Protocol reference: https://developer.signalwire.com/freeswitch/FreeSWITCH-Explained/Client-and-Developer-Interfaces/Event-Socket-Library/
package esl

import (
	"bufio"
	"errors"
	"fmt"
	"io"
	"net/textproto"
	"net/url"
	"strconv"
	"strings"
)

// maxBodyBytes bounds a single message body. Channel data and events are a
// few kilobytes; anything far larger is a protocol error, not data.
const maxBodyBytes = 1 << 20

// Headers holds decoded header values. Keys are kept exactly as FreeSWITCH
// sends them (for example "Unique-ID", "variable_sip_h_X-Alotempo-Source").
type Headers map[string]string

// Get returns the header value or "".
func (h Headers) Get(name string) string { return h[name] }

// Message is one frame read from the socket.
type Message struct {
	Headers Headers
	Body    []byte
}

// ContentType returns the frame's Content-Type.
func (m Message) ContentType() string { return m.Headers.Get("Content-Type") }

// ErrProtocol reports a malformed frame.
var ErrProtocol = errors.New("esl: protocol error")

// readMessage reads one frame: headers, a blank line, then Content-Length
// bytes of body when present.
func readMessage(r *bufio.Reader) (Message, error) {
	headers, err := readHeaders(r, false)
	if err != nil {
		return Message{}, err
	}
	msg := Message{Headers: headers}
	if lengthText := headers.Get("Content-Length"); lengthText != "" {
		length, err := strconv.Atoi(lengthText)
		if err != nil || length < 0 || length > maxBodyBytes {
			return Message{}, fmt.Errorf("%w: content length %q", ErrProtocol, lengthText)
		}
		msg.Body = make([]byte, length)
		if _, err := io.ReadFull(r, msg.Body); err != nil {
			return Message{}, err
		}
	}
	return msg, nil
}

// readHeaders reads "Name: value" lines up to a blank line. Event bodies
// (text/event-plain) URL-encode their values; frame headers do not.
func readHeaders(r *bufio.Reader, urlEncoded bool) (Headers, error) {
	tp := textproto.NewReader(r)
	headers := Headers{}
	for {
		line, err := tp.ReadLine()
		if err != nil {
			if errors.Is(err, io.EOF) && len(headers) > 0 {
				return headers, nil
			}
			return nil, err
		}
		if line == "" {
			if len(headers) == 0 {
				// FreeSWITCH separates frames with blank lines; skip them.
				continue
			}
			return headers, nil
		}
		name, value, ok := strings.Cut(line, ":")
		if !ok {
			return nil, fmt.Errorf("%w: header line without colon", ErrProtocol)
		}
		value = strings.TrimSpace(value)
		if urlEncoded {
			decoded, err := url.PathUnescape(value)
			if err != nil {
				return nil, fmt.Errorf("%w: header %q not URL-encoded", ErrProtocol, name)
			}
			value = decoded
		}
		headers[strings.TrimSpace(name)] = value
	}
}

// parseEventPlain decodes a text/event-plain body: URL-encoded headers,
// then an optional body of its own Content-Length.
func parseEventPlain(body []byte) (Event, error) {
	r := bufio.NewReader(strings.NewReader(string(body)))
	headers, err := readHeaders(r, true)
	if err != nil {
		return Event{}, err
	}
	event := Event{Headers: headers}
	if lengthText := headers.Get("Content-Length"); lengthText != "" {
		length, err := strconv.Atoi(lengthText)
		if err != nil || length < 0 || length > maxBodyBytes {
			return Event{}, fmt.Errorf("%w: event content length %q", ErrProtocol, lengthText)
		}
		event.Body = make([]byte, length)
		if _, err := io.ReadFull(r, event.Body); err != nil {
			return Event{}, err
		}
	}
	return event, nil
}

// Event is a FreeSWITCH event for this call's channel.
type Event struct {
	Headers Headers
	Body    []byte
}

// Name returns the event name, such as CHANNEL_HANGUP.
func (e Event) Name() string { return e.Headers.Get("Event-Name") }

// Variable returns a channel variable carried by the event.
func (e Event) Variable(name string) string { return e.Headers.Get("variable_" + name) }

// validCommandText rejects values that would break out of a command line
// or header and inject further commands.
func validCommandText(value string) bool {
	return !strings.ContainsAny(value, "\r\n\x00")
}
