package esl

import (
	"context"
	"errors"
	"log/slog"
	"net"
	"net/netip"
	"sync"
	"time"
)

// Handler drives one call. It returns when call control is done with the
// call; the connection is closed afterwards.
type Handler func(ctx context.Context, c *Conn)

// Server accepts outbound connections from FreeSWITCH media nodes.
type Server struct {
	// Allowed lists the networks media nodes connect from. Connections
	// from anywhere else are closed before a byte is read (defence in
	// depth behind the security groups).
	Allowed []netip.Prefix
	// HandshakeTimeout bounds the connect/myevents/linger exchange.
	HandshakeTimeout time.Duration
	Handler          Handler
	Logger           *slog.Logger

	mu       sync.Mutex
	listener net.Listener
	active   sync.WaitGroup
	draining bool
}

// Serve accepts connections until the listener closes. Each call runs in
// its own goroutine with a context that is not cancelled by Shutdown, so
// calls in progress continue while the server drains.
func (s *Server) Serve(listener net.Listener) error {
	s.mu.Lock()
	s.listener = listener
	s.mu.Unlock()
	for {
		conn, err := listener.Accept()
		if err != nil {
			if errors.Is(err, net.ErrClosed) {
				return nil
			}
			var temporary interface{ Timeout() bool }
			if errors.As(err, &temporary) && temporary.Timeout() {
				continue
			}
			return err
		}
		if !s.allowed(conn.RemoteAddr()) {
			s.Logger.Warn("event socket connection refused", "reason", "address not allowed")
			_ = conn.Close()
			continue
		}
		s.mu.Lock()
		if s.draining {
			s.mu.Unlock()
			_ = conn.Close()
			continue
		}
		s.active.Add(1)
		s.mu.Unlock()
		go s.serveConn(conn)
	}
}

func (s *Server) serveConn(conn net.Conn) {
	defer s.active.Done()
	defer func() { _ = conn.Close() }()

	handshake, cancel := context.WithTimeout(context.Background(), s.HandshakeTimeout)
	c, err := establish(handshake, conn)
	cancel()
	if err != nil {
		s.Logger.Warn("event socket handshake failed", "error", err)
		return
	}
	s.Handler(context.Background(), c)
}

func (s *Server) allowed(addr net.Addr) bool {
	tcp, ok := addr.(*net.TCPAddr)
	if !ok {
		return false
	}
	ip, ok := netip.AddrFromSlice(tcp.IP)
	if !ok {
		return false
	}
	ip = ip.Unmap()
	for _, prefix := range s.Allowed {
		if prefix.Contains(ip) {
			return true
		}
	}
	return false
}

// Shutdown stops accepting new calls and waits for calls in progress to
// finish or for ctx to end, whichever comes first (rulebook 05: deploys
// never drop calls; the orchestrator's stop timeout bounds the wait).
func (s *Server) Shutdown(ctx context.Context) error {
	s.mu.Lock()
	s.draining = true
	listener := s.listener
	s.mu.Unlock()
	if listener != nil {
		_ = listener.Close()
	}
	finished := make(chan struct{})
	go func() {
		s.active.Wait()
		close(finished)
	}()
	select {
	case <-finished:
		return nil
	case <-ctx.Done():
		return ctx.Err()
	}
}
