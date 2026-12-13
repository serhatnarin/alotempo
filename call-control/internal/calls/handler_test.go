package calls

import (
	"context"
	"io"
	"log/slog"
	"regexp"
	"strings"
	"sync"
	"testing"
	"time"

	"github.com/serhatnarin/alotempo/call-control/internal/esl"
	"github.com/serhatnarin/alotempo/call-control/internal/store"
)

const (
	tenantA = "0194a3b2-7c1d-7e00-8000-00000000000a"
	agent1  = "0194a3b2-7c1d-7e00-8000-000000000001"
	agent2  = "0194a3b2-7c1d-7e00-8000-000000000002"
	queueA  = "0194a3b2-7c1d-7e00-8000-0000000000q1"
	numberA = "0194a3b2-7c1d-7e00-8000-0000000000n1"
)

// fakeStore records calls and serves a scripted agent pool.
type fakeStore struct {
	mu        sync.Mutex
	route     store.NumberRoute
	routeOK   bool
	agentTen  map[string]string
	policy    store.OutboundPolicy
	available []string
	busy      map[string]string
	noState   map[string]bool
	records   map[string]*store.CallRecord
	answered  map[string]string
	ended     map[string]string
	released  []string
}

func newStore() *fakeStore {
	return &fakeStore{
		route:    store.NumberRoute{TenantID: tenantA, PhoneNumberID: numberA, QueueID: queueA, RingTimeoutSeconds: 20, MaxWaitSeconds: 60},
		routeOK:  true,
		agentTen: map[string]string{agent1: tenantA, agent2: tenantA},
		policy:   store.OutboundPolicy{AllowedPrefixes: []string{"+90"}, CallerID: "+441632960001", PhoneNumberID: numberA, CarrierRouteSet: 100},
		busy:     map[string]string{},
		noState:  map[string]bool{},
		records:  map[string]*store.CallRecord{},
		answered: map[string]string{},
		ended:    map[string]string{},
	}
}

func (s *fakeStore) ResolveNumber(_ context.Context, e164 string) (store.NumberRoute, bool, error) {
	return s.route, s.routeOK && e164 == "+441632960001", nil
}

func (s *fakeStore) ResolveAgent(_ context.Context, userID string) (string, bool, error) {
	t, ok := s.agentTen[userID]
	return t, ok, nil
}

func (s *fakeStore) LoadOutboundPolicy(context.Context, string) (store.OutboundPolicy, error) {
	return s.policy, nil
}

func (s *fakeStore) ReserveAgent(_ context.Context, _, _, callID string, exclude []string) (string, bool, error) {
	s.mu.Lock()
	defer s.mu.Unlock()
next:
	for _, a := range s.available {
		if _, busy := s.busy[a]; busy {
			continue
		}
		for _, e := range exclude {
			if e == a {
				continue next
			}
		}
		s.busy[a] = callID
		return a, true, nil
	}
	return "", false, nil
}

func (s *fakeStore) ClaimAgentForOutbound(_ context.Context, _, userID, callID string) (bool, error) {
	s.mu.Lock()
	defer s.mu.Unlock()
	if _, busy := s.busy[userID]; busy || s.noState[userID] {
		return false, nil
	}
	s.busy[userID] = callID
	return true, nil
}

func (s *fakeStore) ReleaseAgent(_ context.Context, _, userID, callID string, _ bool) error {
	s.mu.Lock()
	defer s.mu.Unlock()
	if s.busy[userID] == callID {
		delete(s.busy, userID)
	}
	s.released = append(s.released, userID)
	return nil
}

func (s *fakeStore) StartCallRecord(_ context.Context, r store.CallRecord) error {
	s.mu.Lock()
	defer s.mu.Unlock()
	s.records[r.ID] = &r
	return nil
}

func (s *fakeStore) AnswerCallRecord(_ context.Context, _, callID, userID string, _ time.Time) error {
	s.mu.Lock()
	defer s.mu.Unlock()
	s.answered[callID] = userID
	return nil
}

func (s *fakeStore) EndCallRecord(_ context.Context, _, callID string, _ time.Time, cause string) error {
	s.mu.Lock()
	defer s.mu.Unlock()
	s.ended[callID] = cause
	return nil
}

func (s *fakeStore) onlyRecord(t *testing.T) *store.CallRecord {
	t.Helper()
	if len(s.records) != 1 {
		t.Fatalf("call records = %d, want 1", len(s.records))
	}
	for _, r := range s.records {
		return r
	}
	return nil
}

// fakeChannel scripts FreeSWITCH: bridge answers when the target agent
// or destination is in answer.
type fakeChannel struct {
	mu        sync.Mutex
	data      esl.Headers
	answer    map[string]bool
	executed  []string
	bridgedAt time.Time
	hungUp    chan struct{}
	hangOnce  sync.Once
	cause     string
}

func newChannel(source string, extra map[string]string) *fakeChannel {
	data := esl.Headers{
		"Unique-ID":                        "fs-1",
		"variable_sip_network_ip":          "10.20.1.5",
		"variable_sip_h_X-Alotempo-Source": source,
	}
	for k, v := range extra {
		data[k] = v
	}
	return &fakeChannel{data: data, answer: map[string]bool{}, hungUp: make(chan struct{})}
}

func (c *fakeChannel) Channel() esl.Headers { return c.data }

func (c *fakeChannel) Execute(_ context.Context, app, arg string) (esl.Event, error) {
	c.mu.Lock()
	defer c.mu.Unlock()
	c.executed = append(c.executed, app+" "+arg)
	if app == "bridge" {
		for target, ok := range c.answer {
			if ok && strings.Contains(arg, "sip:"+target+"@") {
				c.bridgedAt = time.Now()
				c.hangup("NORMAL_CLEARING")
				return esl.Event{}, nil
			}
		}
		return esl.Event{Headers: esl.Headers{"variable_originate_disposition": "NO_ANSWER"}}, nil
	}
	if app == "respond" {
		c.hangup("CALL_REJECTED")
	}
	return esl.Event{}, nil
}

func (c *fakeChannel) hangup(cause string) {
	c.hangOnce.Do(func() { c.cause = cause; close(c.hungUp) })
}

func (c *fakeChannel) Hangup(_ context.Context, cause string) error {
	c.mu.Lock()
	defer c.mu.Unlock()
	c.executed = append(c.executed, "hangup "+cause)
	c.hangup(cause)
	return nil
}

func (c *fakeChannel) HungUp() <-chan struct{} { return c.hungUp }
func (c *fakeChannel) BridgedAt() time.Time {
	c.mu.Lock()
	defer c.mu.Unlock()
	return c.bridgedAt
}
func (c *fakeChannel) ResetBridge() {
	c.mu.Lock()
	defer c.mu.Unlock()
	c.bridgedAt = time.Time{}
}
func (c *fakeChannel) HangupCause() string {
	c.mu.Lock()
	defer c.mu.Unlock()
	return c.cause
}

func (c *fakeChannel) commands() []string {
	c.mu.Lock()
	defer c.mu.Unlock()
	return append([]string(nil), c.executed...)
}

type fakeMetrics struct {
	mu       sync.Mutex
	outcomes []string
}

func (m *fakeMetrics) CallFinished(direction, outcome string) {
	m.mu.Lock()
	defer m.mu.Unlock()
	m.outcomes = append(m.outcomes, direction+":"+outcome)
}
func (m *fakeMetrics) QueueWait(time.Duration, bool) {}

func newHandler(s *fakeStore, logs io.Writer) (*Handler, *fakeMetrics) {
	m := &fakeMetrics{}
	return &Handler{
		Store: s, Metrics: m, Logger: slog.New(slog.NewJSONHandler(logs, nil)),
		EdgePort: 5060, PollInterval: 10 * time.Millisecond, Now: time.Now,
	}, m
}

func inboundChannel() *fakeChannel {
	return newChannel("carrier", map[string]string{
		"Caller-Destination-Number":         "+441632960001",
		"Caller-Caller-ID-Number":           "+905321234567",
		"variable_sip_h_X-Alotempo-Carrier": "100",
	})
}

func TestInboundCallGoesToTheFirstFreeAgentWhoAnswers(t *testing.T) {
	s := newStore()
	s.available = []string{agent1, agent2}
	ch := inboundChannel()
	ch.answer[agent2] = true // agent1 does not pick up
	var logs strings.Builder
	h, m := newHandler(s, &logs)

	h.Handle(context.Background(), ch)

	r := s.onlyRecord(t)
	if r.Direction != "inbound" || r.ToE164 != "+441632960001" || r.FromE164 != "+905321234567" || r.QueueID != queueA || r.CarrierRouteSet != 100 {
		t.Errorf("record = %+v", r)
	}
	if s.answered[r.ID] != agent2 {
		t.Errorf("answered by %q, want agent2", s.answered[r.ID])
	}
	if s.ended[r.ID] != "NORMAL_CLEARING" {
		t.Errorf("end cause = %q", s.ended[r.ID])
	}
	if len(s.busy) != 0 {
		t.Errorf("agents still reserved: %v", s.busy)
	}
	cmds := ch.commands()
	if cmds[0] != "ring_ready " || !strings.Contains(cmds[1], "sip:"+agent1+"@10.20.1.5:5060") || !strings.Contains(cmds[2], "sip:"+agent2+"@") {
		t.Errorf("commands = %q", cmds)
	}
	if m.outcomes[0] != "inbound:answered" {
		t.Errorf("outcome = %v", m.outcomes)
	}
	assertNoNumbersInLogs(t, logs.String())
}

func TestInboundCallTimesOutWhenNobodyIsFree(t *testing.T) {
	s := newStore()
	s.route.MaxWaitSeconds = 0
	ch := inboundChannel()
	h, m := newHandler(s, io.Discard)

	h.Handle(context.Background(), ch)

	r := s.onlyRecord(t)
	if s.ended[r.ID] != "NO_ANSWER" || m.outcomes[0] != "inbound:queue_timeout" {
		t.Errorf("ended %q, outcome %v", s.ended[r.ID], m.outcomes)
	}
}

func TestInboundCallerHangingUpWhileWaitingIsAbandoned(t *testing.T) {
	s := newStore()
	ch := inboundChannel()
	h, m := newHandler(s, io.Discard)
	go func() {
		time.Sleep(30 * time.Millisecond)
		ch.hangup("ORIGINATOR_CANCEL")
	}()

	h.Handle(context.Background(), ch)

	r := s.onlyRecord(t)
	if s.ended[r.ID] != "ORIGINATOR_CANCEL" || m.outcomes[0] != "inbound:abandoned" {
		t.Errorf("ended %q, outcome %v", s.ended[r.ID], m.outcomes)
	}
}

func TestInboundRefusals(t *testing.T) {
	cases := map[string]struct {
		mutate   func(*fakeStore, *fakeChannel)
		response string
	}{
		"national format": {func(_ *fakeStore, c *fakeChannel) { c.data["Caller-Destination-Number"] = "01632960001" }, "404 Not Found"},
		"unknown number":  {func(s *fakeStore, _ *fakeChannel) { s.routeOK = false }, "404 Not Found"},
		"number unrouted": {func(s *fakeStore, _ *fakeChannel) { s.route.QueueID = "" }, "480 Temporarily Unavailable"},
	}
	for name, tc := range cases {
		t.Run(name, func(t *testing.T) {
			s := newStore()
			ch := inboundChannel()
			tc.mutate(s, ch)
			h, _ := newHandler(s, io.Discard)
			h.Handle(context.Background(), ch)
			if cmds := ch.commands(); len(cmds) != 1 || cmds[0] != "respond "+tc.response {
				t.Errorf("commands = %q", cmds)
			}
			if len(s.records) != 0 {
				t.Error("refused call left a call record")
			}
		})
	}
}

func outboundChannel(destination string) *fakeChannel {
	return newChannel("browser", map[string]string{
		"Caller-Destination-Number":       destination,
		"variable_sip_h_X-Alotempo-Agent": "1797200000:" + agent1,
	})
}

func TestOutboundCallUsesTheTenantCallerIDAndRoute(t *testing.T) {
	s := newStore()
	ch := outboundChannel("+905321234567")
	ch.answer["+905321234567"] = true
	h, m := newHandler(s, io.Discard)

	h.Handle(context.Background(), ch)

	r := s.onlyRecord(t)
	if r.Direction != "outbound" || r.UserID != agent1 || r.FromE164 != "+441632960001" || r.ToE164 != "+905321234567" || r.CarrierRouteSet != 100 {
		t.Errorf("record = %+v", r)
	}
	cmds := ch.commands()
	if len(cmds) != 1 || !strings.Contains(cmds[0], "sip_h_X-Alotempo-Route-Set=100") || !strings.Contains(cmds[0], "origination_caller_id_number=+441632960001") {
		t.Errorf("commands = %q", cmds)
	}
	if _, ok := s.answered[r.ID]; !ok || len(s.busy) != 0 || m.outcomes[0] != "outbound:answered" {
		t.Errorf("answered %v, busy %v, outcome %v", s.answered, s.busy, m.outcomes)
	}
}

func TestOutboundRefusals(t *testing.T) {
	cases := map[string]struct {
		mutate   func(*fakeStore, *fakeChannel)
		response string
	}{
		"no verified agent":        {func(_ *fakeStore, c *fakeChannel) { delete(c.data, "variable_sip_h_X-Alotempo-Agent") }, "403 Forbidden"},
		"agent of inactive tenant": {func(s *fakeStore, _ *fakeChannel) { delete(s.agentTen, agent1) }, "403 Forbidden"},
		"destination not E.164":    {func(_ *fakeStore, c *fakeChannel) { c.data["Caller-Destination-Number"] = "05321234567" }, "484 Address Incomplete"},
		"outside the allow-list":   {func(_ *fakeStore, c *fakeChannel) { c.data["Caller-Destination-Number"] = "+882123456789" }, "403 Forbidden"},
		"empty allow-list":         {func(s *fakeStore, _ *fakeChannel) { s.policy.AllowedPrefixes = nil }, "403 Forbidden"},
		"no caller id":             {func(s *fakeStore, _ *fakeChannel) { s.policy.CallerID = "" }, "403 Forbidden"},
		"agent already on a call":  {func(s *fakeStore, _ *fakeChannel) { s.busy[agent1] = "other" }, "486 Busy Here"},
		"agent never signed on":    {func(s *fakeStore, _ *fakeChannel) { s.noState[agent1] = true }, "486 Busy Here"},
	}
	for name, tc := range cases {
		t.Run(name, func(t *testing.T) {
			s := newStore()
			ch := outboundChannel("+905321234567")
			tc.mutate(s, ch)
			h, _ := newHandler(s, io.Discard)
			h.Handle(context.Background(), ch)
			if cmds := ch.commands(); len(cmds) != 1 || cmds[0] != "respond "+tc.response {
				t.Errorf("commands = %q", cmds)
			}
			if len(s.records) != 0 {
				t.Error("refused call left a call record")
			}
		})
	}
}

func TestUnknownSourceIsRefused(t *testing.T) {
	s := newStore()
	ch := newChannel("", nil)
	h, _ := newHandler(s, io.Discard)
	h.Handle(context.Background(), ch)
	if cmds := ch.commands(); len(cmds) != 1 || cmds[0] != "respond 403 Forbidden" {
		t.Errorf("commands = %q", cmds)
	}
}

func TestCallIDsAreVersion7AndOrdered(t *testing.T) {
	pattern := regexp.MustCompile(`^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$`)
	first, _ := NewCallID(time.UnixMilli(1797200000000))
	second, _ := NewCallID(time.UnixMilli(1797200000001))
	if !pattern.MatchString(first) || !pattern.MatchString(second) {
		t.Fatalf("not UUIDv7: %s %s", first, second)
	}
	if first >= second {
		t.Errorf("ids not time-ordered: %s >= %s", first, second)
	}
}

func assertNoNumbersInLogs(t *testing.T, logs string) {
	t.Helper()
	if logs == "" {
		t.Fatal("no logs written")
	}
	for _, number := range []string{"905321234567", "441632960001"} {
		if strings.Contains(logs, number) {
			t.Fatalf("phone number in logs: %s", logs)
		}
	}
}
