# 02 · Architecture and Multi-Tenancy

## Tenant isolation (zero cross-tenant leakage)
- Every tenant-owned row carries a non-null `tenant_id` (UUID) with a foreign key, included in every index and unique constraint where relevant.
- **PostgreSQL Row-Level Security** is enabled and FORCED on every tenant table. The application sets `app.tenant_id` per transaction; the app DB role is not table owner and has no `BYPASSRLS`. Laravel global scopes are a second layer, never the only one.
- Object storage: one bucket per environment, key prefix `tenants/{tenant_id}/…`, access only via short-lived pre-signed URLs issued after an authorization check. Per-tenant KMS data keys for recordings and documents (envelope encryption) so a tenant can be crypto-shredded.
- Vector/RAG indexes, caches (Redis key prefix), queues (job payload carries `tenant_id`, re-validated in the worker), search indexes, webhooks, SIP trunks, numbers, WhatsApp/Meta credentials, AI configs: all tenant-scoped.
- Cross-tenant operations exist only in a separate, audited platform-admin context with its own role and just-in-time elevation.
- Automated tests prove that tenant A cannot read, write, list, infer or enumerate tenant B data through any API, job, export, webhook or file URL (see 08).
- Tenant-facing IDs are UUIDv7 or ULIDs, never sequential integers.

## Service shape
- Start as a well-modularised Laravel monolith (domain modules: Identity, Tenancy, Telephony, Routing/ACD, Agent Desktop, Recording, QA, Messaging, AI, Billing/Wallet, Reporting, Integrations). Real-time media runs as separate services (see 05). Extract services only via ADR when a measured need exists.
- Asynchronous work via queues (Laravel Horizon on Redis/ElastiCache, or SQS via ADR). Jobs are idempotent and retry-safe with dead-letter handling.
- Domain events through an outbox table to guarantee delivery to webhooks and analytics.
- Money and billing: integer minor units plus ISO 4217 currency, double-entry ledger for wallet movements, idempotency keys on every charge, no floats. Balances are derived from the ledger, never edited directly.

## Configuration
- 12-factor configuration. Environment-specific values in AWS SSM Parameter Store/Secrets Manager; tenant-level settings in the database with validation and audit.
- Vendor identifiers (Bedrock model IDs, ElevenLabs voice IDs, SIP carrier routes, rates) are data, never code constants.
- Feature flags (database-backed, per tenant) for rollout and kill switches.

## Hosting baseline
- AWS `eu-central-1` (Frankfurt), behind Cloudflare (DNS, WAF, DDoS, TLS). Multi-AZ for every stateful component.
- Database: Amazon RDS (or Aurora) PostgreSQL, Multi-AZ, encrypted, automated backups with point-in-time recovery. Not a self-managed database on an app server.
- App servers provisioned by Laravel Forge or IaC (decision in 90); all infrastructure described in Terraform/OpenTofu regardless.
- Data residency: tenant data stays in the EU region unless a tenant contract and ADR say otherwise. Turkish tenants: see KVKK transfer rules in 04.
