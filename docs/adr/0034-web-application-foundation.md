---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0034: Web application foundation and how tenant isolation is wired

## Context and problem statement

ADR-0005 chose a shared schema with `tenant_id`, forced row-level security (RLS) and an application role without `BYPASSRLS`. The first application code has to turn that into a mechanism that cannot be bypassed by a forgotten scope, a reused worker or a provisioning shortcut, and the quality gates have to run on the PHP and PostgreSQL versions we deploy.

## Decision outcome

- **Location and runtime.** The Laravel 13 application lives in `web/`. PHP 8.5 (newest supported release, rulebook 07) via the official `php:8.5.x-cli-trixie` image pinned by digest; Composer 2.9 copied from its pinned image.
- **Two database roles.** `alotempo_owner` owns the schema and runs migrations only. `alotempo_app` is what the application connects as: `NOBYPASSRLS`, owns nothing. Connections `pgsql` (app) and `pgsql_owner` (migrations).
- **Policy.** Every tenant table has `ENABLE` + `FORCE ROW LEVEL SECURITY` and one policy `tenant_isolation`: `USING` and `WITH CHECK` `tenant_id = app_current_tenant()`, where `app_current_tenant()` reads the session setting `app.tenant_id`. No tenant bound means no rows.
- **Binding (refines ADR-0005).** `TenantContext` sets `app.tenant_id` for the database session and the `IdentifyTenant` middleware clears it when the request terminates; `TenantContext::run()` scopes jobs and commands and restores the previous binding. The container binding is scoped per request or job. ADR-0005 named `SET LOCAL` per transaction; a session setting with a mandatory reset gives the same isolation without forcing every request into one transaction. Consequence: a transaction-mode connection pooler must never sit between the app and PostgreSQL (RDS Proxy pins such sessions, which is acceptable).
- **Host resolution.** `tenant_id_for_host(text)` is a `SECURITY DEFINER` function owned by `alotempo_owner`, executable only by `alotempo_app`, returning only the id of an active tenant. Because FORCE RLS binds the owner too, `tenants` and `tenant_domains` carry a second policy `owner_read` (SELECT, owner role only); a test asserts no other cross-tenant policy exists.
- **Provisioning without a bypass role.** `ProvisionTenant` (and `php artisan tenant:provision`) generates a UUIDv7, binds it, then inserts, so new tenants pass the same `WITH CHECK` as everything else. Seeders create nothing.
- **Second layer.** The `BelongsToTenant` Eloquent scope filters by the bound tenant and stamps `tenant_id` on create; with no tenant bound it returns nothing.
- **Quality gates.** CI job `web` builds the Dockerfile `test` stage (locked dependencies, unprivileged user) and runs Pint, Larastan level 8 and PHPUnit against a PostgreSQL 18 service with the real two-role setup (`web/database/roles/local-and-ci.sql`). Local hooks run Pint on commit and the tests on push.

### Consequences

- Good: isolation holds even when application code forgets a scope; the tests prove it with raw queries that skip Eloquent.
- Good: the same image stage that tests the code is the base for the runtime image.
- Bad: two database credentials per environment (owner and app); both live in Secrets Manager.
- Neutral: every future tenant table must call `RowLevelSecurity::enableForTenantTable()`; the isolation test enumerates tables with `tenant_id` and fails if one is not forced.
