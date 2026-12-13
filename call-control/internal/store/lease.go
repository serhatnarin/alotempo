package store

import (
	"context"
	"errors"
	"fmt"
	"time"

	"github.com/jackc/pgx/v5"
)

// LeaseStaleAfter is how long an instance may miss heartbeats before the
// others treat it as dead. Heartbeats run every LeaseStaleAfter/6.
const LeaseStaleAfter = 30 * time.Second

// ErrLeaseLost means this instance's lease no longer exists.
var ErrLeaseLost = errors.New("store: lease lost")

// Register records this instance's lease.
func (s *Store) Register(ctx context.Context) error {
	_, err := s.pool.Exec(ctx, "INSERT INTO call_control_instances (id) VALUES ($1)", s.instance)
	if err != nil {
		return fmt.Errorf("store: register instance: %w", err)
	}
	return nil
}

// Heartbeat renews the lease. It fails if the lease is gone (another
// instance judged this one dead and released its agents): the caller must
// then stop taking calls, as its reservations are no longer protected.
func (s *Store) Heartbeat(ctx context.Context) error {
	tag, err := s.pool.Exec(ctx, "UPDATE call_control_instances SET heartbeat_at = now() WHERE id = $1", s.instance)
	if err != nil {
		return fmt.Errorf("store: heartbeat: %w", err)
	}
	if tag.RowsAffected() != 1 {
		return ErrLeaseLost
	}
	return nil
}

// Deregister removes the lease after a clean drain.
func (s *Store) Deregister(ctx context.Context) error {
	_, err := s.pool.Exec(ctx, "DELETE FROM call_control_instances WHERE id = $1", s.instance)
	if err != nil {
		return fmt.Errorf("store: deregister instance: %w", err)
	}
	return nil
}

// ReleaseOrphans frees agents reserved by instances whose lease is stale
// or gone, and closes those calls' records with cause CALL_CONTROL_LOST.
// It returns how many reservations were released. Safe to run from every
// instance at once: each tenant's release is one statement under
// row-level security.
func (s *Store) ReleaseOrphans(ctx context.Context) (int, error) {
	rows, err := s.pool.Query(ctx, "SELECT tenants_with_orphaned_reservations($1::interval)", LeaseStaleAfter.String())
	if err != nil {
		return 0, fmt.Errorf("store: orphaned tenants: %w", err)
	}
	tenants, err := pgx.CollectRows(rows, pgx.RowTo[string])
	if err != nil {
		return 0, fmt.Errorf("store: orphaned tenants: %w", err)
	}
	released := 0
	for _, tenant := range tenants {
		err := s.inTenant(ctx, tenant, func(tx pgx.Tx) error {
			var n int
			err := tx.QueryRow(ctx, `
				WITH orphaned AS (
					SELECT a.user_id, a.active_call_id AS call_id
					FROM agent_states a
					WHERE a.active_call_id IS NOT NULL
					  AND NOT EXISTS (
						SELECT 1 FROM call_control_instances i
						WHERE i.id = a.reserved_by AND i.heartbeat_at >= now() - $1::interval)
					FOR UPDATE OF a
				), freed AS (
					UPDATE agent_states a
					SET active_call_id = NULL, reserved_by = NULL
					FROM orphaned o
					WHERE a.user_id = o.user_id AND a.active_call_id = o.call_id
					RETURNING a.user_id
				), closed AS (
					UPDATE call_records r
					SET ended_at = now(), hangup_cause = 'CALL_CONTROL_LOST'
					FROM orphaned o
					WHERE r.id = o.call_id AND r.ended_at IS NULL
					RETURNING r.id
				)
				SELECT count(*) FROM freed`, LeaseStaleAfter.String()).Scan(&n)
			released += n
			return err
		})
		if err != nil {
			return released, fmt.Errorf("store: release orphans: %w", err)
		}
	}
	// Leases dead for an hour carry no reservations any more.
	if _, err := s.pool.Exec(ctx, "DELETE FROM call_control_instances WHERE heartbeat_at < now() - interval '1 hour'"); err != nil {
		return released, fmt.Errorf("store: prune leases: %w", err)
	}
	return released, nil
}
