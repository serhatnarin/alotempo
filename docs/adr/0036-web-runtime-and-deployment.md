---
status: accepted
date: 2026-12-13
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0036: Web runtime image, password-free database access and deployment

## Context and problem statement

The web application has to run in the ECS clusters behind the Cloudflare Tunnel (ADR-0025), reach PostgreSQL with the two-role model (ADR-0005, ADR-0034), and change schema safely on every release, in staging automatically and in production only after the owner's approval (ADR-0030).

## Decision outcome

- **Runtime.** FrankenPHP (Caddy with embedded PHP 8.5), official image pinned by digest, serving plain HTTP on 8080 inside the VPC. Unprivileged user, read-only root filesystem, writable scratch volumes only for Laravel's caches and Caddy's state. The entrypoint builds config, route, event and view caches from the task's environment. Logs are JSON on stderr. Classic (non-worker) mode first; worker mode later, once measured.
- **One artefact.** The same image (tag = Git tree hash of `web/`) is built once, pushed to the staging registry, replicated to production, and promoted unchanged.
- **Architecture.** x86-64 for the web image, built natively on the CI runners; arm64 would need emulated builds of PHP extensions. Revisit when arm64 runners are available to this repository.
- **No database passwords.** `alotempo_owner` and `alotempo_app` sign in with IAM authentication tokens (`rds_iam`). The task role of the web service may connect only as `alotempo_app`; the migration task's role only as `alotempo_owner` and to read the RDS-managed master secret. TLS uses `verify-full` against the committed RDS regional CA bundle.
- **Role bootstrap and migrations.** A one-off migration task runs `db:bootstrap-roles` as the RDS master user (idempotent: creates the roles, grants `rds_iam`, hands the `public` schema to the owner) and then `migrate --force` as the owner. It runs before the web service rolls to the new image, in the same apply; migrations stay backward compatible (expand, migrate, contract), so old tasks keep working during the roll.
- **Routing.** ECS Service Connect: the web service publishes `web:8080`; cloudflared is a client and the tunnel's origin is `http://web:8080`. The web security group accepts 8080 only from the connector.
- **Sessions and cache** use PostgreSQL tables until the Valkey integration (IAM tokens) lands.

### Consequences

- Good: no secret to leak or rotate for the database; least privilege per task; reproducible, scanned, single artefact.
- Bad: IAM authentication caps new connections per second per instance (documented RDS limit); acceptable at current scale and revisited with RDS Proxy if connection churn grows.
