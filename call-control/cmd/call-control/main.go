// Command call-control drives every call on the alotempo media plane
// (ADR-0007, ADR-0041, ADR-0042). FreeSWITCH media nodes connect to it
// once per call over the outbound event socket.
package main

import (
	"context"
	"errors"
	"log/slog"
	"net"
	"net/http"
	"os"
	"os/signal"
	"syscall"
	"time"

	"github.com/prometheus/client_golang/prometheus"
	"github.com/prometheus/client_golang/prometheus/collectors"
	"github.com/prometheus/client_golang/prometheus/promhttp"

	"github.com/serhatnarin/alotempo/call-control/internal/calls"
	"github.com/serhatnarin/alotempo/call-control/internal/config"
	"github.com/serhatnarin/alotempo/call-control/internal/esl"
	"github.com/serhatnarin/alotempo/call-control/internal/store"
)

type metrics struct {
	finished  *prometheus.CounterVec
	queueWait *prometheus.HistogramVec
	active    prometheus.Gauge
}

func newMetrics(registry *prometheus.Registry) *metrics {
	m := &metrics{
		finished: prometheus.NewCounterVec(prometheus.CounterOpts{
			Name: "alotempo_call_control_calls_total",
			Help: "Calls handled, by direction and outcome.",
		}, []string{"direction", "outcome"}),
		queueWait: prometheus.NewHistogramVec(prometheus.HistogramOpts{
			Name:    "alotempo_call_control_queue_wait_seconds",
			Help:    "Time inbound callers waited before an agent answered or the wait ended.",
			Buckets: []float64{1, 2, 5, 10, 20, 30, 60, 120, 300, 600},
		}, []string{"answered"}),
		active: prometheus.NewGauge(prometheus.GaugeOpts{
			Name: "alotempo_call_control_active_calls",
			Help: "Calls currently driven by this instance.",
		}),
	}
	registry.MustRegister(m.finished, m.queueWait, m.active,
		collectors.NewGoCollector(), collectors.NewProcessCollector(collectors.ProcessCollectorOpts{}))
	return m
}

func (m *metrics) CallFinished(direction, outcome string) {
	m.finished.WithLabelValues(direction, outcome).Inc()
}

func (m *metrics) QueueWait(d time.Duration, answered bool) {
	label := "false"
	if answered {
		label = "true"
	}
	m.queueWait.WithLabelValues(label).Observe(d.Seconds())
}

func main() {
	if len(os.Args) == 2 && os.Args[1] == "healthcheck" {
		os.Exit(healthcheck())
	}
	logger := slog.New(slog.NewJSONHandler(os.Stdout, &slog.HandlerOptions{Level: slog.LevelInfo}))
	if err := run(logger); err != nil {
		logger.Error("call control stopped", "error", err)
		os.Exit(1)
	}
}

// healthcheck is the container health check: the runtime image has no
// shell or HTTP client, so the binary checks its own ops endpoint.
func healthcheck() int {
	address := os.Getenv("OPS_ADDRESS")
	if address == "" {
		return 1
	}
	client := &http.Client{Timeout: 3 * time.Second}
	resp, err := client.Get("http://" + address + "/health")
	if err != nil {
		return 1
	}
	_ = resp.Body.Close()
	if resp.StatusCode != http.StatusNoContent {
		return 1
	}
	return 0
}

func run(logger *slog.Logger) error {
	cfg, err := config.Load()
	if err != nil {
		return err
	}

	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGTERM, syscall.SIGINT)
	defer stop()

	pool, err := store.Connect(ctx, cfg.Database)
	if err != nil {
		return err
	}
	defer pool.Close()
	instanceID, err := calls.NewCallID(time.Now())
	if err != nil {
		return err
	}
	logger = logger.With("instance", instanceID)
	db := store.New(pool, instanceID)
	if err := db.Register(ctx); err != nil {
		return err
	}

	registry := prometheus.NewRegistry()
	m := newMetrics(registry)
	handler := &calls.Handler{
		Store: db, Metrics: m, Logger: logger,
		EdgePort: cfg.EdgeSIPPort, PollInterval: cfg.PollInterval, Now: time.Now,
	}
	server := &esl.Server{
		Allowed:          cfg.MediaNodeCIDRs,
		HandshakeTimeout: cfg.HandshakeTimeout,
		Logger:           logger,
		Handler: func(callCtx context.Context, c *esl.Conn) {
			m.active.Inc()
			defer m.active.Dec()
			handler.Handle(callCtx, c)
		},
	}

	listener, err := net.Listen("tcp", cfg.ListenAddress)
	if err != nil {
		return err
	}

	ops := http.NewServeMux()
	ops.Handle("GET /metrics", promhttp.HandlerFor(registry, promhttp.HandlerOpts{}))
	draining := make(chan struct{})
	ops.HandleFunc("GET /health", func(w http.ResponseWriter, r *http.Request) {
		select {
		case <-draining:
			http.Error(w, "draining", http.StatusServiceUnavailable)
			return
		default:
		}
		pingCtx, cancel := context.WithTimeout(r.Context(), 2*time.Second)
		defer cancel()
		if err := db.Ping(pingCtx); err != nil {
			http.Error(w, "database unavailable", http.StatusServiceUnavailable)
			return
		}
		w.WriteHeader(http.StatusNoContent)
	})
	opsServer := &http.Server{Addr: cfg.OpsAddress, Handler: ops, ReadHeaderTimeout: 5 * time.Second}

	errs := make(chan error, 2)
	go func() { errs <- server.Serve(listener) }()
	go func() {
		if err := opsServer.ListenAndServe(); !errors.Is(err, http.ErrServerClosed) {
			errs <- err
		}
	}()
	leaseLost := make(chan error, 1)
	go maintainLease(ctx, db, logger, leaseLost)
	logger.Info("call control started", "listen", cfg.ListenAddress)

	var stopErr error
	select {
	case <-ctx.Done():
	case err := <-errs:
		if err != nil {
			return err
		}
	case err := <-leaseLost:
		// Another instance may already have released this one's agents;
		// take no new calls, finish the current ones and restart.
		logger.Error("lease lost, draining", "error", err)
		stopErr = err
	}

	// Drain: refuse new calls, let calls in progress finish (rulebook 05).
	close(draining)
	logger.Info("draining", "timeout", cfg.DrainTimeout.String())
	drainCtx, cancel := context.WithTimeout(context.Background(), cfg.DrainTimeout)
	defer cancel()
	drainErr := server.Shutdown(drainCtx)
	shutdownCtx, cancelOps := context.WithTimeout(context.Background(), 5*time.Second)
	defer cancelOps()
	_ = opsServer.Shutdown(shutdownCtx)
	if drainErr != nil {
		return errors.New("drain timeout reached with calls still in progress")
	}
	if stopErr != nil {
		return stopErr
	}
	deregisterCtx, cancelDeregister := context.WithTimeout(context.Background(), 5*time.Second)
	defer cancelDeregister()
	if err := db.Deregister(deregisterCtx); err != nil {
		logger.Error("lease not removed; it expires on its own", "error", err)
	}
	logger.Info("call control stopped cleanly")
	return nil
}

// maintainLease renews this instance's lease and releases reservations of
// instances whose leases have expired. A lease that cannot be renewed for
// longer than it stays valid is reported as lost.
func maintainLease(ctx context.Context, db *store.Store, logger *slog.Logger, lost chan<- error) {
	interval := store.LeaseStaleAfter / 6
	ticker := time.NewTicker(interval)
	defer ticker.Stop()
	lastRenewed := time.Now()
	for {
		select {
		case <-ctx.Done():
			return
		case <-ticker.C:
		}
		tickCtx, cancel := context.WithTimeout(ctx, interval)
		err := db.Heartbeat(tickCtx)
		if err == nil {
			lastRenewed = time.Now()
		} else {
			logger.Warn("lease renewal failed", "error", err)
			if time.Since(lastRenewed) >= store.LeaseStaleAfter || errors.Is(err, store.ErrLeaseLost) {
				cancel()
				lost <- err
				return
			}
		}
		if released, err := db.ReleaseOrphans(tickCtx); err != nil {
			logger.Warn("orphan release failed", "error", err)
		} else if released > 0 {
			logger.Warn("released agents held by a dead instance", "count", released)
		}
		cancel()
	}
}
