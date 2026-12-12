# 07 · Stack and Code Standards

## Stack (verify against official docs at project kickoff; changes via ADR)
- Backend: **Laravel 13** (current major, released March 2026), **PHP 8.4+** (use the newest stable PHP that all dependencies support; Laravel 13 needs ≥ 8.3).
- Database: **PostgreSQL**, minimum major 17; use the newest major supported by Amazon RDS and pgvector at kickoff (PostgreSQL 18 is current and available on RDS as of late 2025). `pgvector` for RAG.
- Cache/queues: Redis (ElastiCache) with Laravel Horizon; WebSockets via Laravel Reverb or a managed equivalent (ADR).
- Frontend: decided by ADR (for example Inertia + Vue/React with TypeScript strict mode).
- Hosting: AWS `eu-central-1` behind Cloudflare, Laravel Forge for app servers if chosen (see 90); Terraform/OpenTofu for all infrastructure.
- Only LTS or actively supported versions. Upgrade majors within 6 months of release unless an ADR defers it.

## Code quality
- PHP: PSR-12 via Laravel Pint, PHPStan/Larastan at max level achievable (≥ level 8), Rector for upgrades, strict types in every file.
- TypeScript: `strict: true`, ESLint + Prettier, no `any` without justification.
- No dead code, commented-out code, or suppressed static-analysis errors without a linked issue.
- Domain logic in services/actions, not controllers or models; DTOs/value objects for money, phone numbers (E.164 via libphonenumber), durations, tenant IDs.
- Dates stored as UTC `timestamptz`, converted at the edge using the tenant/user time zone.

## Database and migrations
- Every change is a migration in Git. Zero-downtime pattern: expand → migrate data → contract, across separate releases. No destructive change in the same release that stops using a column.
- Migrations reviewed by CODEOWNERS, tested on a production-sized anonymised dataset for anything touching large tables, with `CONCURRENTLY` index builds and lock timeouts.
- Seeds and factories never contain real personal data.

## API design
- REST, JSON, OpenAPI 3.1 spec in `docs/api/` generated or validated in CI; the spec is the contract.
- Versioned in the URL (`/api/v1/…`). Breaking changes only in a new major version; old versions get ≥ 12 months deprecation with `Deprecation` and `Sunset` headers.
- Idempotency-Key header on all POSTs that create or charge. Cursor pagination. RFC 9457 problem+json errors. Rate-limit headers.
- Webhooks versioned and signed (see 03), with delivery logs and replay for tenants.
