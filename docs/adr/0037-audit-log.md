---
status: accepted
date: 2026-12-13
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0037: Append-only, tamper-evident tenant audit log

## Context and problem statement

Rulebook 03 requires an append-only, tamper-evident log of security-relevant events (sign-ins, MFA changes, role changes, exports, recording access, configuration and billing changes, platform-staff access) that tenants can view and export. It must hold even if application code has a bug, and a later edit or deletion must be detectable.

## Considered options

1. Application-level table with application-computed hashes.
2. PostgreSQL table with database-computed per-tenant hash chain, append-only by grants and triggers.
3. External ledger service (for example an immutable ledger database).

## Decision outcome

Option 2.

- **Table `audit_events`**: tenant, per-tenant sequence, time (database clock), actor type (user, platform staff, system) and id, action (`domain.object.verb`), target type and id, IP, user agent, request id, JSON context (safe before/after values only, never secrets, codes or call content), previous hash and hash.
- **Hash chain in the database.** A `BEFORE INSERT` trigger takes a per-tenant advisory lock, numbers the event and stores `sha256(previous hash || canonical event)`. The application cannot choose the sequence, time or hash.
- **Append-only for every role.** The application role holds only `SELECT, INSERT`; triggers refuse `UPDATE`, `DELETE` and `TRUNCATE` for every role, the schema owner included. Only a superuser disabling triggers can edit a row, and the chain then exposes it.
- **Verification** is a database function, `audit_chain_status(tenant)`, run as the caller (row-level security still applies) and exposed as `php artisan audit:verify <tenant>`. Scheduled verification with alerting arrives with the observability stack.
- **Isolation**: forced row-level security like every tenant table.
- **Request ids**: every request gets a server-generated UUIDv7 (`X-Request-Id`, log context, audit events); client-supplied ids are not trusted.
- **First events**: sign-in success and failure, lockout, sign-out, password reset and change, two-factor enable, confirm, disable and failed codes, recovery codes generated and used. A failed sign-in for an unknown address records no identifier, so the log never collects what someone typed.
- **Retention** (rulebook 04 default 2 years) is enforced by the retention jobs under their own ADR, through a single audited purge path; until then nothing is deleted.

### Consequences

- Good: tamper evidence and isolation do not depend on application code; tenants can be given verifiable exports.
- Bad: inserts for one tenant are serialised (fine at audit volumes); the chain detects tampering but does not prevent a superuser from tampering, so the database master credential stays in Secrets Manager and is used only by the migration task (ADR-0036). Anchoring chain heads outside the database (for example in the log-archive account's Object Lock bucket) is a later hardening step.
