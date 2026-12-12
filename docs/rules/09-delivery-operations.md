# 09 · Delivery and Operations

## CI/CD (GitHub Actions)
- Pipeline on every push to `main`: install with lock files → Pint/ESLint → PHPStan → tests (parallel) → OpenAPI validation → SAST, dependency, secret and container scans → build immutable artefact → SBOM.
- Direct push to `main` (see 01): local hooks gate the push; CI on `main` gates deployment. A failing `main` blocks all deploys until fixed.
- Environments: local (Docker), preview/ephemeral per PR where practical, staging (production-like, anonymised data), production. Promotion of the same artefact; no building on production servers.
- Deploys are zero-downtime (rolling or blue/green), automatic to staging, gated to production with release notes. Database migrations run as a separate, observable step. Instant rollback path tested quarterly.
- Infrastructure changes via Terraform/OpenTofu plans reviewed in PRs; no manual console changes (drift detection).

## Observability
- OpenTelemetry for traces, metrics and logs; correlation via request ID and call ID propagated across web, queues and media services.
- Structured JSON logs with redaction (04). Central log store with retention per 04.
- Dashboards per domain: API, queues, media servers, TURN, carriers, AI, billing. Real-time call quality dashboard.
- Alerts are actionable, routed to on-call, each linked to a runbook in `docs/runbooks/`.

## SLOs (initial targets, reviewed quarterly)
- Agent web app and API availability: 99.95% monthly.
- Voice service (ability to place/receive calls): 99.99% monthly.
- API latency: p95 < 300 ms, p99 < 1 s for read endpoints.
- Call setup p95 < 2 s; MOS ≥ 4.0 for 95% of calls.
- Webhook delivery: 99.9% within 60 s.
- Error budgets govern release pace: when exhausted, reliability work takes priority over features.

## Resilience and disaster recovery
- Multi-AZ for all stateful services; RDS automated backups + PITR; cross-region encrypted backup copies.
- Targets: RPO ≤ 5 minutes, RTO ≤ 1 hour for core platform. Restore drills quarterly, with evidence.
- Graceful degradation: if AI or a carrier fails, calls continue (fallback routes, AI features disabled not blocking).

## Incidents
- Severity levels SEV1–SEV4 with response targets (SEV1: acknowledge 15 min, status update every 30 min).
- Tenant-facing status page. Blameless post-mortem with action items for every SEV1/SEV2 within 5 working days.
- Personal-data breaches: assess immediately; notify tenants (controllers) without undue delay so they can meet the GDPR 72-hour and KVKK 72-hour authority deadlines.
