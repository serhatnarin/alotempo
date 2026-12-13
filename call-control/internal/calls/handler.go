// Package calls drives each call FreeSWITCH hands to call control
// (ADR-0007, ADR-0041, ADR-0042): inbound carrier calls wait in their
// number's queue until an available agent answers; agents' browser calls
// go out through the carrier route of the tenant's caller ID, within the
// tenant's destination allow-list.
package calls

import (
	"context"
	"crypto/rand"
	"encoding/binary"
	"fmt"
	"log/slog"
	"strconv"
	"time"

	"github.com/serhatnarin/alotempo/call-control/internal/esl"
	"github.com/serhatnarin/alotempo/call-control/internal/routing"
	"github.com/serhatnarin/alotempo/call-control/internal/store"
)

// Store is the database access the handler needs.
type Store interface {
	ResolveNumber(ctx context.Context, e164 string) (store.NumberRoute, bool, error)
	ResolveAgent(ctx context.Context, userID string) (string, bool, error)
	LoadOutboundPolicy(ctx context.Context, tenantID string) (store.OutboundPolicy, error)
	ReserveAgent(ctx context.Context, tenantID, queueID, callID string, exclude []string) (string, bool, error)
	ClaimAgentForOutbound(ctx context.Context, tenantID, userID, callID string) (bool, error)
	ReleaseAgent(ctx context.Context, tenantID, userID, callID string, talked bool) error
	StartCallRecord(ctx context.Context, r store.CallRecord) error
	AnswerCallRecord(ctx context.Context, tenantID, callID, userID string, at time.Time) error
	EndCallRecord(ctx context.Context, tenantID, callID string, at time.Time, cause string) error
}

// Channel is the call as FreeSWITCH presents it (implemented by *esl.Conn).
type Channel interface {
	Channel() esl.Headers
	Execute(ctx context.Context, app, arg string) (esl.Event, error)
	Hangup(ctx context.Context, cause string) error
	HungUp() <-chan struct{}
	BridgedAt() time.Time
	ResetBridge()
	HangupCause() string
}

// Metrics records call outcomes; implemented with Prometheus in main.
type Metrics interface {
	CallFinished(direction, outcome string)
	QueueWait(d time.Duration, answered bool)
}

// Handler holds the routing settings and dependencies.
type Handler struct {
	Store    Store
	Metrics  Metrics
	Logger   *slog.Logger
	EdgePort int
	// PollInterval is how often a waiting call looks for a free agent.
	PollInterval time.Duration
	// Now is the clock (tests replace it).
	Now func() time.Time
}

// Outcomes recorded in metrics and logs.
const (
	OutcomeAnswered    = "answered"
	OutcomeAbandoned   = "abandoned"
	OutcomeQueueTimout = "queue_timeout"
	OutcomeRejected    = "rejected"
	OutcomeUnanswered  = "unanswered"
	OutcomeFailed      = "failed"
)

// cleanupTimeout bounds the database writes that close a call, which run
// even after the call's own context has ended.
const cleanupTimeout = 5 * time.Second

// Handle drives one call to its end.
func (h *Handler) Handle(ctx context.Context, ch Channel) {
	data := ch.Channel()
	log := h.Logger.With("channel", data.Get("Unique-ID"))
	edgeIP := data.Get("variable_sip_network_ip")

	switch data.Get("variable_sip_h_X-Alotempo-Source") {
	case "carrier":
		h.inbound(ctx, ch, log.With("direction", "inbound"), edgeIP)
	case "browser":
		h.outbound(ctx, ch, log.With("direction", "outbound"), edgeIP)
	default:
		log.Warn("call refused", "reason", "unknown source")
		h.refuse(ctx, ch, "403 Forbidden")
		h.Metrics.CallFinished("unknown", OutcomeRejected)
	}
}

func (h *Handler) refuse(ctx context.Context, ch Channel, response string) {
	if _, err := ch.Execute(ctx, "respond", response); err != nil {
		_ = ch.Hangup(ctx, "CALL_REJECTED")
	}
}

func (h *Handler) inbound(ctx context.Context, ch Channel, log *slog.Logger, edgeIP string) {
	data := ch.Channel()
	dialled, ok := routing.NormalizeE164(data.Get("Caller-Destination-Number"))
	if !ok {
		log.Info("call refused", "reason", "dialled number is not E.164")
		h.refuse(ctx, ch, "404 Not Found")
		h.Metrics.CallFinished("inbound", OutcomeRejected)
		return
	}
	route, found, err := h.Store.ResolveNumber(ctx, dialled)
	if err != nil {
		log.Error("call failed", "reason", "number lookup", "error", err)
		h.refuse(ctx, ch, "503 Service Unavailable")
		h.Metrics.CallFinished("inbound", OutcomeFailed)
		return
	}
	if !found {
		log.Info("call refused", "reason", "number not assigned")
		h.refuse(ctx, ch, "404 Not Found")
		h.Metrics.CallFinished("inbound", OutcomeRejected)
		return
	}
	log = log.With("tenant", route.TenantID)
	if route.QueueID == "" {
		log.Info("call refused", "reason", "number has no queue")
		h.refuse(ctx, ch, "480 Temporarily Unavailable")
		h.Metrics.CallFinished("inbound", OutcomeRejected)
		return
	}

	callID, err := NewCallID(h.Now())
	if err != nil {
		log.Error("call failed", "reason", "call id", "error", err)
		h.refuse(ctx, ch, "503 Service Unavailable")
		return
	}
	log = log.With("call", callID, "queue", route.QueueID)
	caller, _ := routing.NormalizeE164(data.Get("Caller-Caller-ID-Number"))
	routeSet, _ := strconv.Atoi(data.Get("variable_sip_h_X-Alotempo-Carrier"))
	if routeSet < routing.MinCarrierRouteSet {
		routeSet = 0
	}
	started := h.Now()
	if err := h.Store.StartCallRecord(ctx, store.CallRecord{
		ID: callID, TenantID: route.TenantID, Direction: "inbound",
		FromE164: caller, ToE164: dialled, PhoneNumberID: route.PhoneNumberID,
		QueueID: route.QueueID, CarrierRouteSet: routeSet, StartedAt: started,
	}); err != nil {
		log.Error("call failed", "reason", "call record", "error", err)
		h.refuse(ctx, ch, "503 Service Unavailable")
		h.Metrics.CallFinished("inbound", OutcomeFailed)
		return
	}

	outcome, cause := h.queue(ctx, ch, log, route, callID, caller, edgeIP, started)
	h.finish(ch, log, route.TenantID, callID, "inbound", outcome, cause)
}

// queue offers the call to available members until one answers, the
// caller hangs up or the queue's maximum wait passes.
func (h *Handler) queue(ctx context.Context, ch Channel, log *slog.Logger, route store.NumberRoute, callID, caller, edgeIP string, started time.Time) (outcome, cause string) {
	if _, err := ch.Execute(ctx, "ring_ready", ""); err != nil {
		return OutcomeAbandoned, ""
	}
	deadline := started.Add(time.Duration(route.MaxWaitSeconds) * time.Second)
	var tried []string

	for {
		select {
		case <-ch.HungUp():
			h.Metrics.QueueWait(h.Now().Sub(started), false)
			return OutcomeAbandoned, ""
		default:
		}
		if !h.Now().Before(deadline) {
			h.Metrics.QueueWait(h.Now().Sub(started), false)
			_ = ch.Hangup(ctx, "NO_ANSWER")
			return OutcomeQueueTimout, "NO_ANSWER"
		}

		agent, found, err := h.Store.ReserveAgent(ctx, route.TenantID, route.QueueID, callID, tried)
		if err != nil {
			log.Error("agent reservation failed", "error", err)
		}
		if !found {
			if len(tried) > 0 && err == nil {
				// Everyone available has been offered the call once;
				// start a new round after the pause.
				tried = nil
			}
			if !h.pause(ch, deadline) {
				h.Metrics.QueueWait(h.Now().Sub(started), false)
				return OutcomeAbandoned, ""
			}
			continue
		}

		dial, err := routing.AgentDialString(edgeIP, h.EdgePort, agent, route.RingTimeoutSeconds, caller)
		if err != nil {
			h.release(log, route.TenantID, agent, callID, false)
			log.Error("call failed", "reason", "dial string", "error", err)
			_ = ch.Hangup(ctx, "NORMAL_TEMPORARY_FAILURE")
			return OutcomeFailed, "NORMAL_TEMPORARY_FAILURE"
		}
		ch.ResetBridge()
		_, execErr := ch.Execute(ctx, "bridge", dial)
		if answeredAt := ch.BridgedAt(); !answeredAt.IsZero() {
			h.Metrics.QueueWait(answeredAt.Sub(started), true)
			if err := h.Store.AnswerCallRecord(context.Background(), route.TenantID, callID, agent, answeredAt); err != nil {
				log.Error("call record answer failed", "error", err)
			}
			h.release(log, route.TenantID, agent, callID, true)
			log.Info("call answered", "agent", agent)
			return OutcomeAnswered, ""
		}
		h.release(log, route.TenantID, agent, callID, false)
		tried = append(tried, agent)
		if execErr != nil {
			return OutcomeAbandoned, ""
		}
	}
}

// pause waits one poll interval; false when the caller hung up meanwhile.
func (h *Handler) pause(ch Channel, deadline time.Time) bool {
	wait := h.PollInterval
	if remaining := deadline.Sub(h.Now()); remaining < wait {
		wait = remaining
	}
	if wait <= 0 {
		return true
	}
	timer := time.NewTimer(wait)
	defer timer.Stop()
	select {
	case <-ch.HungUp():
		return false
	case <-timer.C:
		return true
	}
}

func (h *Handler) outbound(ctx context.Context, ch Channel, log *slog.Logger, edgeIP string) {
	data := ch.Channel()
	agent, ok := routing.AgentFromEdgeHeader(data.Get("variable_sip_h_X-Alotempo-Agent"))
	if !ok {
		log.Warn("call refused", "reason", "no verified agent")
		h.refuse(ctx, ch, "403 Forbidden")
		h.Metrics.CallFinished("outbound", OutcomeRejected)
		return
	}
	log = log.With("agent", agent)
	tenantID, found, err := h.Store.ResolveAgent(ctx, agent)
	if err != nil {
		log.Error("call failed", "reason", "agent lookup", "error", err)
		h.refuse(ctx, ch, "503 Service Unavailable")
		h.Metrics.CallFinished("outbound", OutcomeFailed)
		return
	}
	if !found {
		log.Warn("call refused", "reason", "agent unknown or tenant inactive")
		h.refuse(ctx, ch, "403 Forbidden")
		h.Metrics.CallFinished("outbound", OutcomeRejected)
		return
	}
	log = log.With("tenant", tenantID)

	destination, ok := routing.NormalizeE164(data.Get("Caller-Destination-Number"))
	if !ok {
		log.Info("call refused", "reason", "destination is not E.164")
		h.refuse(ctx, ch, "484 Address Incomplete")
		h.Metrics.CallFinished("outbound", OutcomeRejected)
		return
	}
	policy, err := h.Store.LoadOutboundPolicy(ctx, tenantID)
	if err != nil {
		log.Error("call failed", "reason", "outbound policy", "error", err)
		h.refuse(ctx, ch, "503 Service Unavailable")
		h.Metrics.CallFinished("outbound", OutcomeFailed)
		return
	}
	if !routing.DestinationAllowed(destination, policy.AllowedPrefixes) {
		log.Info("call refused", "reason", "destination not in allow-list")
		h.refuse(ctx, ch, "403 Forbidden")
		h.Metrics.CallFinished("outbound", OutcomeRejected)
		return
	}
	if policy.CallerID == "" {
		log.Info("call refused", "reason", "tenant has no caller id")
		h.refuse(ctx, ch, "403 Forbidden")
		h.Metrics.CallFinished("outbound", OutcomeRejected)
		return
	}

	callID, err := NewCallID(h.Now())
	if err != nil {
		log.Error("call failed", "reason", "call id", "error", err)
		h.refuse(ctx, ch, "503 Service Unavailable")
		return
	}
	log = log.With("call", callID)
	claimed, err := h.Store.ClaimAgentForOutbound(ctx, tenantID, agent, callID)
	if err != nil {
		log.Error("call failed", "reason", "agent claim", "error", err)
		h.refuse(ctx, ch, "503 Service Unavailable")
		h.Metrics.CallFinished("outbound", OutcomeFailed)
		return
	}
	if !claimed {
		log.Info("call refused", "reason", "agent busy or without state")
		h.refuse(ctx, ch, "486 Busy Here")
		h.Metrics.CallFinished("outbound", OutcomeRejected)
		return
	}

	if err := h.Store.StartCallRecord(ctx, store.CallRecord{
		ID: callID, TenantID: tenantID, Direction: "outbound",
		FromE164: policy.CallerID, ToE164: destination, PhoneNumberID: policy.PhoneNumberID,
		UserID: agent, CarrierRouteSet: policy.CarrierRouteSet, StartedAt: h.Now(),
	}); err != nil {
		h.release(log, tenantID, agent, callID, false)
		log.Error("call failed", "reason", "call record", "error", err)
		h.refuse(ctx, ch, "503 Service Unavailable")
		h.Metrics.CallFinished("outbound", OutcomeFailed)
		return
	}

	dial, err := routing.CarrierDialString(edgeIP, h.EdgePort, policy.CarrierRouteSet, destination, policy.CallerID)
	outcome, cause := OutcomeUnanswered, ""
	if err != nil {
		log.Error("call failed", "reason", "dial string", "error", err)
		_ = ch.Hangup(ctx, "NORMAL_TEMPORARY_FAILURE")
		outcome, cause = OutcomeFailed, "NORMAL_TEMPORARY_FAILURE"
	} else {
		event, _ := ch.Execute(ctx, "bridge", dial)
		if answeredAt := ch.BridgedAt(); !answeredAt.IsZero() {
			outcome = OutcomeAnswered
			if err := h.Store.AnswerCallRecord(context.Background(), tenantID, callID, "", answeredAt); err != nil {
				log.Error("call record answer failed", "error", err)
			}
		} else if c := event.Variable("originate_disposition"); c != "" {
			cause = c
		}
	}
	h.release(log, tenantID, agent, callID, outcome == OutcomeAnswered)
	h.finish(ch, log, tenantID, callID, "outbound", outcome, cause)
}

func (h *Handler) release(log *slog.Logger, tenantID, agent, callID string, talked bool) {
	ctx, cancel := context.WithTimeout(context.Background(), cleanupTimeout)
	defer cancel()
	if err := h.Store.ReleaseAgent(ctx, tenantID, agent, callID, talked); err != nil {
		log.Error("agent release failed", "agent", agent, "error", err)
	}
}

// finish closes the call record. The hangup cause FreeSWITCH reports wins
// over the one call control chose, as it is what actually happened.
func (h *Handler) finish(ch Channel, log *slog.Logger, tenantID, callID, direction, outcome, cause string) {
	if c := ch.HangupCause(); c != "" {
		cause = c
	}
	ctx, cancel := context.WithTimeout(context.Background(), cleanupTimeout)
	defer cancel()
	if err := h.Store.EndCallRecord(ctx, tenantID, callID, h.Now(), cause); err != nil {
		log.Error("call record end failed", "error", err)
	}
	h.Metrics.CallFinished(direction, outcome)
	log.Info("call finished", "outcome", outcome, "cause", cause)
}

// NewCallID returns a UUIDv7 (RFC 9562): time-ordered, so call records
// index well, with 74 random bits.
func NewCallID(now time.Time) (string, error) {
	var b [16]byte
	if _, err := rand.Read(b[6:]); err != nil {
		return "", err
	}
	ms := uint64(now.UnixMilli())
	var ts [8]byte
	binary.BigEndian.PutUint64(ts[:], ms)
	copy(b[0:6], ts[2:8])
	b[6] = (b[6] & 0x0f) | 0x70
	b[8] = (b[8] & 0x3f) | 0x80
	return fmt.Sprintf("%x-%x-%x-%x-%x", b[0:4], b[4:6], b[6:8], b[8:10], b[10:16]), nil
}
