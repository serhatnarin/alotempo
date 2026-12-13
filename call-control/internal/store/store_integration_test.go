//go:build integration

// Integration tests against the schema the web application's migrations
// create (ADR-0042). They connect as alotempo_call_control, exactly as in
// production, and seed data as the schema owner.
//
//	CALL_CONTROL_TEST_DSN        call-control role
//	CALL_CONTROL_TEST_OWNER_DSN  schema owner (seeding and clean-up)
package store

import (
	"context"
	"crypto/rand"
	"errors"
	"fmt"
	"os"
	"strings"
	"sync"
	"testing"
	"time"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
)

type fixture struct {
	t     *testing.T
	ctx   context.Context
	owner *pgx.Conn
	store *Store
	pool  *pgxpool.Pool
}

func setup(t *testing.T) *fixture {
	t.Helper()
	ctx := context.Background()
	dsn, ownerDSN := os.Getenv("CALL_CONTROL_TEST_DSN"), os.Getenv("CALL_CONTROL_TEST_OWNER_DSN")
	if dsn == "" || ownerDSN == "" {
		t.Fatal("CALL_CONTROL_TEST_DSN and CALL_CONTROL_TEST_OWNER_DSN must be set for the integration suite")
	}
	owner, err := pgx.Connect(ctx, ownerDSN)
	if err != nil {
		t.Fatal(err)
	}
	pool, err := pgxpool.New(ctx, dsn)
	if err != nil {
		t.Fatal(err)
	}
	st := New(pool, uuid7(t))
	if err := st.Register(ctx); err != nil {
		t.Fatal(err)
	}
	t.Cleanup(func() {
		_ = st.Deregister(context.Background())
		pool.Close()
		_ = owner.Close(ctx)
	})
	return &fixture{t: t, ctx: ctx, owner: owner, store: st, pool: pool}
}

func uuid7(t *testing.T) string {
	t.Helper()
	var b [16]byte
	if _, err := rand.Read(b[:]); err != nil {
		t.Fatal(err)
	}
	b[6] = (b[6] & 0x0f) | 0x70
	b[8] = (b[8] & 0x3f) | 0x80
	return fmt.Sprintf("%x-%x-%x-%x-%x", b[0:4], b[4:6], b[6:8], b[8:10], b[10:16])
}

// exec runs statements as the owner with a tenant bound.
func (f *fixture) exec(tenant, sql string, args ...any) {
	f.t.Helper()
	tx, err := f.owner.Begin(f.ctx)
	if err != nil {
		f.t.Fatal(err)
	}
	defer func() { _ = tx.Rollback(f.ctx) }()
	if _, err := tx.Exec(f.ctx, "SELECT set_config('app.tenant_id', $1, true)", tenant); err != nil {
		f.t.Fatal(err)
	}
	if _, err := tx.Exec(f.ctx, sql, args...); err != nil {
		f.t.Fatalf("%s: %v", strings.Fields(sql)[0], err)
	}
	if err := tx.Commit(f.ctx); err != nil {
		f.t.Fatal(err)
	}
}

type tenantData struct {
	id, queue, number, e164 string
	agents                  []string
}

func randomE164(t *testing.T) string {
	t.Helper()
	var b [5]byte
	if _, err := rand.Read(b[:]); err != nil {
		t.Fatal(err)
	}
	return fmt.Sprintf("+44%010d", (uint64(b[0])<<32|uint64(b[1])<<24|uint64(b[2])<<16|uint64(b[3])<<8|uint64(b[4]))%10000000000)
}

// tenant seeds a tenant with one queue, one number routed to it, and
// agents who are members and available (oldest idle first).
func (f *fixture) tenant(agents int) tenantData {
	f.t.Helper()
	d := tenantData{id: uuid7(f.t), queue: uuid7(f.t), number: uuid7(f.t), e164: randomE164(f.t)}
	slug := "t" + strings.ReplaceAll(d.id, "-", "")[:20]
	f.exec(d.id, "INSERT INTO tenants (id, slug, name) VALUES ($1, $2, 'Test')", d.id, slug)
	f.exec(d.id, "INSERT INTO call_queues (id, tenant_id, name) VALUES ($1, $2, 'Sales')", d.queue, d.id)
	f.exec(d.id, "INSERT INTO phone_numbers (id, tenant_id, e164, carrier_route_set, inbound_queue_id, is_default_caller_id) VALUES ($1, $2, $3, 100, $4, true)",
		d.number, d.id, d.e164, d.queue)
	for i := 0; i < agents; i++ {
		agent := uuid7(f.t)
		f.exec(d.id, "INSERT INTO users (id, tenant_id, name, email, password) VALUES ($1, $2, 'Agent', $3, 'x')", agent, d.id, agent+"@test.invalid")
		f.exec(d.id, "INSERT INTO call_queue_members (tenant_id, queue_id, user_id) VALUES ($1, $2, $3)", d.id, d.queue, agent)
		f.exec(d.id, "INSERT INTO agent_states (user_id, tenant_id, status, status_changed_at) VALUES ($1, $2, 'available', $3)",
			agent, d.id, time.Now().Add(time.Duration(i-agents)*time.Minute))
		d.agents = append(d.agents, agent)
	}
	f.t.Cleanup(func() {
		ctx := context.Background()
		tx, err := f.owner.Begin(ctx)
		if err != nil {
			return
		}
		_, _ = tx.Exec(ctx, "SELECT set_config('app.tenant_id', $1, true)", d.id)
		_, _ = tx.Exec(ctx, "DELETE FROM tenants WHERE id = $1", d.id)
		_ = tx.Commit(ctx)
	})
	return d
}

func TestResolveNumberAndAgent(t *testing.T) {
	f := setup(t)
	a := f.tenant(1)

	route, found, err := f.store.ResolveNumber(f.ctx, a.e164)
	if err != nil || !found {
		t.Fatalf("resolve: %v %v", found, err)
	}
	if route.TenantID != a.id || route.QueueID != a.queue || route.PhoneNumberID != a.number || route.RingTimeoutSeconds != 20 || route.MaxWaitSeconds != 300 {
		t.Errorf("route = %+v", route)
	}
	if _, found, _ := f.store.ResolveNumber(f.ctx, "+440000000000"); found {
		t.Error("unknown number resolved")
	}
	tenant, found, err := f.store.ResolveAgent(f.ctx, a.agents[0])
	if err != nil || !found || tenant != a.id {
		t.Errorf("agent tenant = %q %v %v", tenant, found, err)
	}

	f.exec(a.id, "UPDATE tenants SET status = 'suspended' WHERE id = $1", a.id)
	if _, found, _ := f.store.ResolveNumber(f.ctx, a.e164); found {
		t.Error("number of a suspended tenant resolved")
	}
	if _, found, _ := f.store.ResolveAgent(f.ctx, a.agents[0]); found {
		t.Error("agent of a suspended tenant resolved")
	}
}

func TestNothingIsVisibleWithoutABoundTenantOrAcrossTenants(t *testing.T) {
	f := setup(t)
	a := f.tenant(1)
	b := f.tenant(1)

	var n int
	if err := f.pool.QueryRow(f.ctx, "SELECT count(*) FROM phone_numbers").Scan(&n); err != nil || n != 0 {
		t.Errorf("unbound read saw %d rows (%v)", n, err)
	}
	if _, err := f.pool.Exec(f.ctx, "SELECT * FROM users"); err == nil {
		t.Error("call control could read users")
	}

	// Tenant B bound, tenant A's queue: no agent.
	if _, found, err := f.store.ReserveAgent(f.ctx, b.id, a.queue, uuid7(t), nil); err != nil || found {
		t.Errorf("cross-tenant reservation: %v %v", found, err)
	}
	policy, err := f.store.LoadOutboundPolicy(f.ctx, b.id)
	if err != nil || policy.CallerID != b.e164 {
		t.Errorf("policy = %+v, %v", policy, err)
	}
}

func TestReservationIsLongestIdleFirstAndNeverDoubleBooks(t *testing.T) {
	f := setup(t)
	a := f.tenant(3)

	first, found, err := f.store.ReserveAgent(f.ctx, a.id, a.queue, uuid7(t), nil)
	if err != nil || !found || first != a.agents[0] {
		t.Fatalf("first = %q (%v, %v), want longest idle", first, found, err)
	}
	second, _, _ := f.store.ReserveAgent(f.ctx, a.id, a.queue, uuid7(t), []string{a.agents[1]})
	if second != a.agents[2] {
		t.Errorf("exclusion ignored: %q", second)
	}

	// Release both; the one who talked goes to the back of the line.
	call := uuid7(t)
	f.exec(a.id, "UPDATE agent_states SET active_call_id = NULL")
	if _, _, err := f.store.ReserveAgent(f.ctx, a.id, a.queue, call, nil); err != nil {
		t.Fatal(err)
	}
	if err := f.store.ReleaseAgent(f.ctx, a.id, a.agents[0], call, true); err != nil {
		t.Fatal(err)
	}
	next, _, _ := f.store.ReserveAgent(f.ctx, a.id, a.queue, uuid7(t), nil)
	if next != a.agents[1] {
		t.Errorf("after a talked call the next agent = %q, want agents[1]", next)
	}
	f.exec(a.id, "UPDATE agent_states SET active_call_id = NULL")

	// Twenty concurrent calls, three agents: exactly three reservations,
	// all different.
	var mu sync.Mutex
	got := map[string]int{}
	var wg sync.WaitGroup
	for i := 0; i < 20; i++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			agent, found, err := f.store.ReserveAgent(f.ctx, a.id, a.queue, uuid7(t), nil)
			if err != nil {
				t.Error(err)
			}
			if found {
				mu.Lock()
				got[agent]++
				mu.Unlock()
			}
		}()
	}
	wg.Wait()
	if len(got) != 3 {
		t.Fatalf("reserved %v, want each of 3 agents once", got)
	}
	for agent, count := range got {
		if count != 1 {
			t.Errorf("agent %s reserved %d times", agent, count)
		}
	}
}

func TestOnlyAvailableAgentsAreOffered(t *testing.T) {
	f := setup(t)
	a := f.tenant(2)
	f.exec(a.id, "UPDATE agent_states SET status = 'break' WHERE user_id = $1", a.agents[0])
	f.exec(a.id, "UPDATE agent_states SET status = 'offline' WHERE user_id = $1", a.agents[1])
	if agent, found, _ := f.store.ReserveAgent(f.ctx, a.id, a.queue, uuid7(t), nil); found {
		t.Errorf("reserved %s who is not available", agent)
	}
}

func TestOutboundClaimAndCallRecordLifecycle(t *testing.T) {
	f := setup(t)
	a := f.tenant(1)
	agent, call := a.agents[0], uuid7(t)

	claimed, err := f.store.ClaimAgentForOutbound(f.ctx, a.id, agent, call)
	if err != nil || !claimed {
		t.Fatalf("claim: %v %v", claimed, err)
	}
	if again, _ := f.store.ClaimAgentForOutbound(f.ctx, a.id, agent, uuid7(t)); again {
		t.Fatal("agent claimed twice")
	}

	start := time.Now().UTC().Truncate(time.Millisecond)
	if err := f.store.StartCallRecord(f.ctx, CallRecord{
		ID: call, TenantID: a.id, Direction: "outbound", FromE164: a.e164, ToE164: "+905321234567",
		PhoneNumberID: a.number, UserID: agent, CarrierRouteSet: 100, StartedAt: start,
	}); err != nil {
		t.Fatal(err)
	}
	if err := f.store.AnswerCallRecord(f.ctx, a.id, call, "", start.Add(3*time.Second)); err != nil {
		t.Fatal(err)
	}
	if err := f.store.EndCallRecord(f.ctx, a.id, call, start.Add(63*time.Second), "NORMAL_CLEARING"); err != nil {
		t.Fatal(err)
	}
	if err := f.store.ReleaseAgent(f.ctx, a.id, agent, call, true); err != nil {
		t.Fatal(err)
	}

	var user, cause string
	var answered, ended time.Time
	err = f.owner.QueryRow(f.ctx, `
		WITH bound AS (SELECT set_config('app.tenant_id', $1, false))
		SELECT r.user_id::text, r.hangup_cause, r.answered_at, r.ended_at FROM bound, call_records r WHERE r.id = $2`,
		a.id, call).Scan(&user, &cause, &answered, &ended)
	if err != nil {
		t.Fatal(err)
	}
	if user != agent || cause != "NORMAL_CLEARING" || ended.Sub(answered) != time.Minute {
		t.Errorf("record user=%s cause=%s answered=%s ended=%s", user, cause, answered, ended)
	}
	if claimedAgain, _ := f.store.ClaimAgentForOutbound(f.ctx, a.id, agent, uuid7(t)); !claimedAgain {
		t.Error("agent not released")
	}
}

func TestCallControlCannotChangeWhatItDoesNotOwn(t *testing.T) {
	f := setup(t)
	a := f.tenant(1)
	err := f.store.inTenant(f.ctx, a.id, func(tx pgx.Tx) error {
		_, err := tx.Exec(f.ctx, "UPDATE agent_states SET status = 'available'")
		return err
	})
	if err == nil || !strings.Contains(err.Error(), "permission denied") {
		t.Errorf("status update: %v", err)
	}
	err = f.store.inTenant(f.ctx, a.id, func(tx pgx.Tx) error {
		_, err := tx.Exec(f.ctx, "DELETE FROM call_records")
		return err
	})
	if err == nil || !strings.Contains(err.Error(), "permission denied") {
		t.Errorf("delete call records: %v", err)
	}
}

func TestReservationsOfADeadInstanceAreReleased(t *testing.T) {
	f := setup(t)
	a := f.tenant(2)

	// A second instance reserves an agent, starts a call record and dies.
	dead := New(f.pool, uuid7(t))
	if err := dead.Register(f.ctx); err != nil {
		t.Fatal(err)
	}
	call := uuid7(t)
	agent, found, err := dead.ReserveAgent(f.ctx, a.id, a.queue, call, nil)
	if err != nil || !found {
		t.Fatalf("reserve: %v %v", found, err)
	}
	if err := dead.StartCallRecord(f.ctx, CallRecord{ID: call, TenantID: a.id, Direction: "inbound", ToE164: a.e164, StartedAt: time.Now()}); err != nil {
		t.Fatal(err)
	}
	// The live instance holds the other agent; that must survive.
	liveCall := uuid7(t)
	other, _, _ := f.store.ReserveAgent(f.ctx, a.id, a.queue, liveCall, nil)

	// Still alive: nothing released.
	if n, err := f.store.ReleaseOrphans(f.ctx); err != nil || n != 0 {
		t.Fatalf("released %d while alive (%v)", n, err)
	}

	if _, err := f.pool.Exec(f.ctx, "UPDATE call_control_instances SET heartbeat_at = now() - interval '31 seconds' WHERE id = $1", dead.instance); err != nil {
		t.Fatal(err)
	}
	if n, err := f.store.ReleaseOrphans(f.ctx); err != nil || n != 1 {
		t.Fatalf("released %d, want 1 (%v)", n, err)
	}
	if err := dead.Heartbeat(f.ctx); err != nil {
		t.Fatalf("stale lease should still renew until pruned: %v", err)
	}

	again, found, _ := f.store.ReserveAgent(f.ctx, a.id, a.queue, uuid7(t), nil)
	if !found || again != agent {
		t.Errorf("freed agent not reservable: %q", again)
	}
	if claimed, _ := f.store.ClaimAgentForOutbound(f.ctx, a.id, other, uuid7(t)); claimed {
		t.Error("the live instance's reservation was released")
	}

	var cause string
	if err := f.owner.QueryRow(f.ctx, `
		WITH bound AS (SELECT set_config('app.tenant_id', $1, false))
		SELECT r.hangup_cause FROM bound, call_records r WHERE r.id = $2 AND r.ended_at IS NOT NULL`, a.id, call).Scan(&cause); err != nil || cause != "CALL_CONTROL_LOST" {
		t.Errorf("orphaned call record cause = %q (%v)", cause, err)
	}
}

func TestALostLeaseIsReported(t *testing.T) {
	f := setup(t)
	gone := New(f.pool, uuid7(t))
	if err := gone.Heartbeat(f.ctx); !errors.Is(err, ErrLeaseLost) {
		t.Fatalf("err = %v, want ErrLeaseLost", err)
	}
}
