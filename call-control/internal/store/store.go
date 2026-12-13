// Package store is call control's access to PostgreSQL (ADR-0042). It
// connects as alotempo_call_control, which has no BYPASSRLS: every query
// on tenant data runs in a transaction bound to one tenant, exactly like
// the web application, and the only cross-tenant reads are the two
// definer functions that return a tenant id for a number or an agent.
package store

import (
	"context"
	"errors"
	"fmt"
	"time"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
)

// Store wraps the connection pool. Every reservation it makes names its
// instance, whose lease (heartbeat) tells the other instances it is alive.
type Store struct {
	pool     *pgxpool.Pool
	instance string
}

// New wraps an existing pool for the instance with the given id.
func New(pool *pgxpool.Pool, instanceID string) *Store {
	return &Store{pool: pool, instance: instanceID}
}

// Ping checks the database is reachable.
func (s *Store) Ping(ctx context.Context) error { return s.pool.Ping(ctx) }

// inTenant runs fn in a transaction bound to one tenant; row-level
// security then limits every statement to that tenant's rows.
func (s *Store) inTenant(ctx context.Context, tenantID string, fn func(pgx.Tx) error) error {
	return pgx.BeginFunc(ctx, s.pool, func(tx pgx.Tx) error {
		if _, err := tx.Exec(ctx, "SELECT set_config('app.tenant_id', $1, true)", tenantID); err != nil {
			return err
		}
		return fn(tx)
	})
}

// NumberRoute is what a dialled number routes to.
type NumberRoute struct {
	TenantID           string
	PhoneNumberID      string
	QueueID            string // empty when the number has no inbound queue
	RingTimeoutSeconds int
	MaxWaitSeconds     int
}

// ResolveNumber finds the tenant and queue for a dialled E.164 number.
// found is false for unknown numbers and numbers of inactive tenants.
func (s *Store) ResolveNumber(ctx context.Context, e164 string) (route NumberRoute, found bool, err error) {
	err = s.pool.QueryRow(ctx, "SELECT tenant_id, phone_number_id FROM tenant_routing_for_number($1)", e164).
		Scan(&route.TenantID, &route.PhoneNumberID)
	if errors.Is(err, pgx.ErrNoRows) {
		return NumberRoute{}, false, nil
	}
	if err != nil {
		return NumberRoute{}, false, fmt.Errorf("store: resolve number: %w", err)
	}
	err = s.inTenant(ctx, route.TenantID, func(tx pgx.Tx) error {
		var queueID *string
		var ring, wait *int16
		err := tx.QueryRow(ctx, `
			SELECT q.id, q.ring_timeout_seconds, q.max_wait_seconds
			FROM phone_numbers p
			LEFT JOIN call_queues q ON q.id = p.inbound_queue_id
			WHERE p.id = $1`, route.PhoneNumberID).Scan(&queueID, &ring, &wait)
		if err != nil {
			return err
		}
		if queueID != nil && ring != nil && wait != nil {
			route.QueueID, route.RingTimeoutSeconds, route.MaxWaitSeconds = *queueID, int(*ring), int(*wait)
		}
		return nil
	})
	if err != nil {
		return NumberRoute{}, false, fmt.Errorf("store: load number route: %w", err)
	}
	return route, true, nil
}

// ResolveAgent returns the tenant of an agent of an active tenant.
func (s *Store) ResolveAgent(ctx context.Context, userID string) (tenantID string, found bool, err error) {
	var id *string
	if err := s.pool.QueryRow(ctx, "SELECT tenant_id_for_agent($1)", userID).Scan(&id); err != nil {
		return "", false, fmt.Errorf("store: resolve agent: %w", err)
	}
	if id == nil {
		return "", false, nil
	}
	return *id, true, nil
}

// OutboundPolicy is what a tenant's agents may dial and as whom.
type OutboundPolicy struct {
	AllowedPrefixes []string
	// CallerID is the tenant's default caller ID number; empty when none
	// is set, in which case no outbound call is placed.
	CallerID        string
	PhoneNumberID   string
	CarrierRouteSet int
}

// LoadOutboundPolicy reads the tenant's allow-list and default caller ID.
func (s *Store) LoadOutboundPolicy(ctx context.Context, tenantID string) (OutboundPolicy, error) {
	var policy OutboundPolicy
	err := s.inTenant(ctx, tenantID, func(tx pgx.Tx) error {
		rows, err := tx.Query(ctx, "SELECT prefix FROM outbound_dial_prefixes ORDER BY prefix")
		if err != nil {
			return err
		}
		policy.AllowedPrefixes, err = pgx.CollectRows(rows, pgx.RowTo[string])
		if err != nil {
			return err
		}
		err = tx.QueryRow(ctx, "SELECT id, e164, carrier_route_set FROM phone_numbers WHERE is_default_caller_id").
			Scan(&policy.PhoneNumberID, &policy.CallerID, &policy.CarrierRouteSet)
		if errors.Is(err, pgx.ErrNoRows) {
			return nil
		}
		return err
	})
	if err != nil {
		return OutboundPolicy{}, fmt.Errorf("store: outbound policy: %w", err)
	}
	return policy, nil
}

// ReserveAgent picks the longest-idle available member of a queue who is
// not on a call and not in exclude, and marks them as on this call. Two
// call-control instances can never reserve the same agent: the candidate
// row is locked with SKIP LOCKED, so a concurrent reservation moves on to
// the next agent instead of waiting or double-booking.
func (s *Store) ReserveAgent(ctx context.Context, tenantID, queueID, callID string, exclude []string) (userID string, found bool, err error) {
	if exclude == nil {
		exclude = []string{}
	}
	err = s.inTenant(ctx, tenantID, func(tx pgx.Tx) error {
		err := tx.QueryRow(ctx, `
			WITH candidate AS (
				SELECT a.user_id
				FROM agent_states a
				JOIN call_queue_members m ON m.user_id = a.user_id AND m.queue_id = $1
				WHERE a.status = 'available' AND a.active_call_id IS NULL
				  AND NOT (a.user_id = ANY($3::uuid[]))
				ORDER BY a.last_call_ended_at ASC NULLS FIRST, a.status_changed_at ASC
				LIMIT 1
				FOR UPDATE OF a SKIP LOCKED
			)
			UPDATE agent_states s SET active_call_id = $2, reserved_by = $4
			FROM candidate
			WHERE s.user_id = candidate.user_id
			RETURNING s.user_id`, queueID, callID, exclude, s.instance).Scan(&userID)
		if errors.Is(err, pgx.ErrNoRows) {
			return nil
		}
		return err
	})
	if err != nil {
		return "", false, fmt.Errorf("store: reserve agent: %w", err)
	}
	return userID, userID != "", nil
}

// ClaimAgentForOutbound marks an agent as on an outbound call they placed.
// It fails (found=false) when the agent has no state row or is already on
// a call: one call per agent.
func (s *Store) ClaimAgentForOutbound(ctx context.Context, tenantID, userID, callID string) (bool, error) {
	var claimed bool
	err := s.inTenant(ctx, tenantID, func(tx pgx.Tx) error {
		tag, err := tx.Exec(ctx, "UPDATE agent_states SET active_call_id = $2, reserved_by = $3 WHERE user_id = $1 AND active_call_id IS NULL", userID, callID, s.instance)
		claimed = tag.RowsAffected() == 1
		return err
	})
	if err != nil {
		return false, fmt.Errorf("store: claim agent: %w", err)
	}
	return claimed, nil
}

// ReleaseAgent frees an agent from a call. When the agent talked on it,
// last_call_ended_at moves, which sends them to the back of the
// longest-idle order; an offer they did not answer does not.
func (s *Store) ReleaseAgent(ctx context.Context, tenantID, userID, callID string, talked bool) error {
	err := s.inTenant(ctx, tenantID, func(tx pgx.Tx) error {
		_, err := tx.Exec(ctx, `
			UPDATE agent_states
			SET active_call_id = NULL,
			    reserved_by = NULL,
			    last_call_ended_at = CASE WHEN $3 THEN now() ELSE last_call_ended_at END
			WHERE user_id = $1 AND active_call_id = $2`, userID, callID, talked)
		return err
	})
	if err != nil {
		return fmt.Errorf("store: release agent: %w", err)
	}
	return nil
}

// CallRecord is the start of a call detail record.
type CallRecord struct {
	ID              string
	TenantID        string
	Direction       string // inbound or outbound
	FromE164        string // empty when unknown or withheld
	ToE164          string
	PhoneNumberID   string
	QueueID         string
	UserID          string
	CarrierRouteSet int // 0 when no carrier leg
	StartedAt       time.Time
}

func truncate(s string, n int) string {
	if len(s) > n {
		return s[:n]
	}
	return s
}

func nullable(s string) *string {
	if s == "" {
		return nil
	}
	return &s
}

// StartCallRecord inserts the call detail record when call control takes
// the call.
func (s *Store) StartCallRecord(ctx context.Context, r CallRecord) error {
	var routeSet *int
	if r.CarrierRouteSet != 0 {
		routeSet = &r.CarrierRouteSet
	}
	err := s.inTenant(ctx, r.TenantID, func(tx pgx.Tx) error {
		_, err := tx.Exec(ctx, `
			INSERT INTO call_records (id, tenant_id, direction, from_e164, to_e164, phone_number_id, queue_id, user_id, carrier_route_set, started_at)
			VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10)`,
			r.ID, r.TenantID, r.Direction, nullable(r.FromE164), nullable(r.ToE164),
			nullable(r.PhoneNumberID), nullable(r.QueueID), nullable(r.UserID), routeSet, r.StartedAt)
		return err
	})
	if err != nil {
		return fmt.Errorf("store: start call record: %w", err)
	}
	return nil
}

// AnswerCallRecord records who answered and when.
func (s *Store) AnswerCallRecord(ctx context.Context, tenantID, callID, userID string, at time.Time) error {
	err := s.inTenant(ctx, tenantID, func(tx pgx.Tx) error {
		_, err := tx.Exec(ctx, "UPDATE call_records SET answered_at = $2, user_id = COALESCE($3, user_id) WHERE id = $1 AND answered_at IS NULL",
			callID, at, nullable(userID))
		return err
	})
	if err != nil {
		return fmt.Errorf("store: answer call record: %w", err)
	}
	return nil
}

// EndCallRecord closes the call detail record.
func (s *Store) EndCallRecord(ctx context.Context, tenantID, callID string, at time.Time, cause string) error {
	err := s.inTenant(ctx, tenantID, func(tx pgx.Tx) error {
		_, err := tx.Exec(ctx, "UPDATE call_records SET ended_at = $2, hangup_cause = $3 WHERE id = $1 AND ended_at IS NULL",
			callID, at, nullable(truncate(cause, 40)))
		return err
	})
	if err != nil {
		return fmt.Errorf("store: end call record: %w", err)
	}
	return nil
}
