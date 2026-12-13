package esl

import (
	"bufio"
	"context"
	"io"
	"log/slog"
	"net"
	"net/netip"
	"testing"
	"time"
)

func startServer(t *testing.T, allowed string, handler Handler) (*Server, string) {
	t.Helper()
	listener, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	s := &Server{
		Allowed:          []netip.Prefix{netip.MustParsePrefix(allowed)},
		HandshakeTimeout: time.Second,
		Handler:          handler,
		Logger:           slog.New(slog.NewTextHandler(io.Discard, nil)),
	}
	go func() { _ = s.Serve(listener) }()
	t.Cleanup(func() { _ = listener.Close() })
	return s, listener.Addr().String()
}

func TestConnectionsFromOutsideTheMediaNetworkAreClosed(t *testing.T) {
	_, addr := startServer(t, "10.20.0.0/16", func(context.Context, *Conn) { t.Error("handler ran") })
	conn, err := net.Dial("tcp", addr)
	if err != nil {
		t.Fatal(err)
	}
	defer conn.Close()
	_ = conn.SetReadDeadline(time.Now().Add(2 * time.Second))
	if _, err := bufio.NewReader(conn).ReadByte(); err != io.EOF {
		t.Fatalf("read = %v, want the server to close without a word", err)
	}
}

func TestShutdownWaitsForCallsInProgress(t *testing.T) {
	release := make(chan struct{})
	started := make(chan struct{})
	s, addr := startServer(t, "127.0.0.0/8", func(context.Context, *Conn) {
		close(started)
		<-release
	})
	conn, err := net.Dial("tcp", addr)
	if err != nil {
		t.Fatal(err)
	}
	defer conn.Close()
	fs := &fakeSwitch{t: t, conn: conn, reader: bufio.NewReader(conn)}
	fs.handshake(map[string]string{"Unique-ID": "call-1"})
	<-started

	short, cancel := context.WithTimeout(context.Background(), 100*time.Millisecond)
	defer cancel()
	if err := s.Shutdown(short); err == nil {
		t.Fatal("shutdown returned while a call was in progress")
	}
	if _, err := net.DialTimeout("tcp", addr, time.Second); err == nil {
		t.Error("new connections still accepted while draining")
	}

	close(release)
	if err := s.Shutdown(context.Background()); err != nil {
		t.Fatalf("shutdown after the call ended: %v", err)
	}
}
