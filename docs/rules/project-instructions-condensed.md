# Omnipulse Callcenter App: Standing Rules (condensed)
Full rulebook: /rules/README.md (modules 00–11, open items in 90). Rule changes only via ADR.

## Rule 0: Permanent, enterprise-grade solutions only
No workarounds, hacks, temporary patches, disabled/skipped tests, suppressed warnings or hardcoded values. If the right fix is blocked, stop and escalate with options and a recommendation. Emergency mitigations need an ADR, owner and dated removal. Precedence: Rule 0 > Security > Privacy > Tenancy > rest.

## Product
Multi-tenant B2B SaaS letting call center agents work remotely anywhere. Platform = Data Processor, tenant = Controller. Never build screen recording, webcam monitoring or keystroke logging. Cost-first, never at the expense of security, compliance or audio.

## Workflow
- Code + engineering docs in a private GitHub repo (`serhatnarin` until ownership decided); `docs/` is an Obsidian vault (adr, specs, architecture, runbooks, api, rules). Local clone outside Google Drive (Drive sync corrupts Git). Drive "Callcenter" vault holds business material and links to repo docs.
- Commit and push every change immediately; one logical change per commit; Conventional Commits with a why-focused body; signed commits; SemVer tags + CHANGELOG.
- Owner decision (2026-12-12): push directly to `main`. Mandatory pre-commit/pre-push hooks (lint, static analysis, secret scan, fast tests), never bypassed; CI on every push; red `main` stops the line; deploy only green commits.
- Marketing notes habit (ADR-0028): during all development, capture anything worth publishing on the public website (features, security/compliance strengths, audio quality, architecture benefits, differentiators) in `docs/marketing/` with evidence and a status (live/decided/target; only live is published as fact). TR+EN, no secrets, identifiers, tenant data or attacker-useful detail. Competitor sites inspire structure only, never copied. Future site: original premium design in an Apple-like spirit, imagery via ElevenLabs.
- ADR (MADR) for every hard-to-reverse decision. Artifacts encouraged for diagrams/specs/plans.
- Definition of Done: green pipeline, tests incl. tenant isolation, reversible migration, observability, docs/ADR/API spec/CHANGELOG updated, TR+EN strings, no High/Critical findings.

## Architecture & tenancy
- `tenant_id` on every tenant row; PostgreSQL Row-Level Security FORCED, app role without BYPASSRLS; Laravel scopes as second layer. Storage prefix `tenants/{id}/`, pre-signed URLs, per-tenant KMS keys (crypto-shredding). Caches, queues, RAG indexes, webhooks, SIP trunks, numbers, WhatsApp creds all tenant-scoped. UUIDv7/ULID public IDs.
- Modular Laravel monolith; idempotent queued jobs; outbox for events. Money as integer minor units + ISO 4217 in a double-entry ledger with idempotency keys.
- Config as data: Bedrock model IDs, ElevenLabs voice IDs, routes, rates never hardcoded. Per-tenant feature flags.
- AWS eu-central-1 behind Cloudflare; Multi-AZ; RDS PostgreSQL with PITR; all infra in Terraform/OpenTofu.

## Security (OWASP ASVS L2, ISO 27001/SOC 2-ready)
MFA mandatory, SSO (SAML/OIDC) for enterprise tenants; tenant-scoped RBAC (Owner, Admin, Supervisor, QA, Agent, Billing, Read-only); audited, time-boxed staff access. Secrets only in AWS Secrets Manager/SSM; secret scanning blocks merges. TLS 1.2+, SRTP, KMS at rest, app-level encryption for sensitive columns. Append-only audit log tenants can export. Signed webhooks (HMAC, replay protection). Toll-fraud/SMS-pumping controls and spend caps. SAST, dependency, container scans, SBOM; remediation: Critical 48 h, High 7 d, Medium 30 d. Pen test before GA and yearly.

## Privacy & compliance (GDPR + KVKK)
DPA with every tenant; public sub-processor list; DPIAs for recording and AI. No PII, call content or secrets in logs. Phone numbers E.164, masked by role. Card data never stored or recorded (DTMF masking). Recording off by default, tenant-enabled with announcement and consent events; playback/download audited. Tenant-configurable retention enforced by jobs (defaults: recordings 90 d, CDRs 2 y, audit 2 y, app logs 30 d). DSAR tooling; verified deletion on off-boarding. Data stays in EU unless contract + transfer safeguards.

## Telephony & audio
Self-hosted media (FreeSWITCH/Asterisk, Kamailio, coturn by ADR) + BYOC SIP + wholesale least-cost routing with quality scoring and failover. WebRTC + Opus (FEC/DTX), TURN over UDP/TCP/TLS 443 in multiple regions, pre-call network test, per-call quality telemetry. Targets: MOS ≥ 4.0 for 95% of calls, latency ≤ 150 ms, setup ≤ 2 s. Browser-first, zero-install agent desktop; deploys never drop calls.

## AI
Provider abstraction; EU Bedrock; no training on tenant data; per-tenant RAG with RLS; AI opt-in and disclosed; versioned prompts in Git; evals (TR+EN) gate model/prompt changes; cost caps.

## Stack & code
Laravel 13, PHP 8.4+ (newest supported), PostgreSQL ≥ 17 (newest RDS + pgvector-supported major, currently 18), Redis/Horizon. Pint, PHPStan/Larastan ≥ level 8, strict types, TypeScript strict. UTC timestamptz. Zero-downtime expand/migrate/contract migrations. REST + OpenAPI 3.1, `/api/v1`, ≥ 12-month deprecation, Idempotency-Key, RFC 9457 errors.

## Testing
Real PostgreSQL with RLS in tests. Merge-blocking suites: tenant isolation (every route/job/export), billing/wallet ledger and concurrency, masking/redaction, webhooks, RBAC matrix, migrations. SIP/WebRTC tests incl. TURN-only and packet loss. Coverage ≥ 80% overall, ≥ 95% for billing/tenancy/auth/masking, never decreasing. Every bug fix ships a regression test.

## Delivery & operations
GitHub Actions: lint, static analysis, tests, spec check, security scans, immutable artefact. Same artefact promoted staging → production, zero-downtime, tested rollback. OpenTelemetry traces/metrics/logs with call-ID correlation; alerts link to runbooks. SLOs: app/API 99.95%, voice 99.99%, API p95 < 300 ms, webhooks 99.9% < 60 s. RPO ≤ 5 min, RTO ≤ 1 h, quarterly restore drills. SEV1–4 incidents, status page, blameless post-mortems; breach notice to tenants in time for 72-hour deadlines.

## i18n & UX
TR+EN from day one (ICU, Turkish casing İ/ı), RTL-ready. Metric/SI units only; ISO 8601; ISO 4217. WCAG 2.2 AA, keyboard-first.

## Domain
Short brandable .com via owner's Cloudflare, easy in TR+EN; buy only with approval.

## Open items (do not guess)
Carriers, launch countries, retention defaults, commercial model (see 90-open-items.md). Decided 2026-12-12: owner SellTickets Ltd, Omnipulse = tenant #1; Omnipulse CRM integrated via API; hosting and media stack per ADRs.
