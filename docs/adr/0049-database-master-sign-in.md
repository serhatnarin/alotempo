---
status: accepted
date: 2026-12-13
deciders: Claude (delegated engineering authority, 2026-12-12)
---

# ADR-0049: The database master user signs in with IAM tokens after the first bootstrap

## Context and problem statement

`db:bootstrap-roles` runs as the RDS master user (`alotempo_admin`) at the start of every release's migration task (ADR-0036). It creates `alotempo_owner`, `alotempo_app` and `alotempo_call_control` and makes each a member of `rds_iam`, so they sign in only with IAM tokens.

On 13 Dec 2026 the second staging migration failed with `PAM authentication failed for user "alotempo_admin"`. RDS's `pg_hba.conf` sends every member of `rds_iam`, direct or indirect, to IAM (PAM) authentication. Since PostgreSQL 16, a role created by a non-superuser with CREATEROLE grants its creator an ADMIN membership in that role. That grant is made by the bootstrap superuser, and only a superuser can revoke it (verified locally on PostgreSQL 16: `permission denied to revoke privileges granted by role "postgres"`). The RDS master is not a superuser. So after it creates the IAM roles, the master is irrevocably an indirect member of `rds_iam`, and RDS refuses its password. The bootstrap also granted the master an inheriting membership in the owner role, which made this certain, but removing that grant alone does not avoid it.

## Considered options

1. Keep the master on password sign-in by removing its memberships. Impossible: the creator's grant cannot be revoked without a superuser.
2. Create the roles through an intermediate role. That role's creator becomes a member of it in turn, so the chain still reaches `rds_iam`.
3. Give the roles passwords instead of IAM tokens. This contradicts ADR-0036 (no database passwords anywhere) and moves secrets into tasks.
4. Accept that the master is IAM-only after the first bootstrap, and make it explicit and configured per environment.

## Decision outcome

Option 4.

- `web-platform` takes `database_admin_sign_in`: `"password"` only for a new database's first release, then `"iam"`. The first bootstrap ends with an explicit `GRANT rds_iam TO CURRENT_USER` and warns that the environment must switch.
- With `"iam"`, the migration task role may `rds-db:connect` as the master. This adds no reach: the task already acted as the master. The master password secret is then no longer readable by the migration execution role nor injected into the task.
- The master's own temporary membership in the owner role (needed to hand over the schema) is granted without INHERIT, only for the transaction, and revoked before commit. A regression test checks that none is left.
- Staging switches to `"iam"` now. Production switches once its last release's failure is confirmed to be this one.

## Consequences

- Good: no database password is used by any task after a database's first release; one fewer secret in flight.
- Good: the bootstrap's effect on the master is explicit and documented instead of incidental.
- Bad: bringing up a new environment takes two releases' worth of configuration (password, then iam). The runbook step and the bootstrap's warning make this visible.
- Break-glass access as the master is by IAM token through the migration task role only; the managed master password remains in Secrets Manager for RDS's own use.
