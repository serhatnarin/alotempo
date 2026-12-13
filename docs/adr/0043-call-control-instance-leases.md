---
status: accepted
date: 2026-12-13
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0043: Call-control instance leases

## Context and problem statement

ADR-0042 reserves agents in PostgreSQL and said a crashed call-control instance leaves reservations "that a sweep clears by checking the live call list". No single component knows the live call list across every instance and media node, so that sweep cannot be built as written. Without a release path, an agent reserved by a dead instance stays "on a call" and never receives another one.

## Considered options

1. Ask every media node for its live channels and release reservations not among them.
2. Time-limited reservations that the holder renews per call.
3. One lease per call-control instance (heartbeat row); every reservation names its instance; surviving instances release reservations of instances whose lease has expired.

## Decision outcome

Chosen option: **3**.

- `call_control_instances` holds one row per running instance, renewed every 5 seconds and treated as dead after 30 seconds.
- `agent_states.reserved_by` names the instance holding a reservation.
- Every instance, every 5 seconds, asks `tenants_with_orphaned_reservations(30 s)` (definer function, tenant ids only) and, per tenant under row-level security, releases those agents and closes their call records with cause `CALL_CONTROL_LOST`.
- An instance that cannot renew its lease for 30 seconds, or finds it gone, stops taking calls, drains and exits; the orchestrator starts a fresh one.
- A clean shutdown drains, then removes its lease.

### Consequences

- Good: an agent is back in service at most about 35 seconds after an instance dies, without any instance knowing another's calls; cost is one small write per instance every 5 seconds.
- Good: works with any number of instances and media nodes.
- Bad: an instance paused for over 30 seconds (network partition from the database) loses its reservations while its calls may still be up; it then drains and restarts, and the agents involved may be offered a second call meanwhile. Accepted: such a pause already means the instance cannot route calls.

This refines ADR-0042's crash recovery; the rest of ADR-0042 stands.
