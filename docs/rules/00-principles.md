# 00 · Principles and Definition of Done

## Product
- Purpose: let call center agents work remotely from anywhere with office-grade call quality, while subscriber call centers (tenants) stay in full control of their data.
- Multi-tenant B2B SaaS. The platform is a Data Processor; each tenant is the Data Controller.
- Agent dignity: no screen recording, webcam monitoring, keystroke logging, or covert activity tracking, ever. Productivity is measured only from call/ticket events (handle time, wrap-up, adherence to schedule).
- Cost-first: lowest sustainable per-minute and infrastructure cost, without compromising security, compliance or audio quality.

## Engineering non-negotiables
1. Rule 0 (permanent solutions only).
2. Tenant isolation is enforced at the database, not only in application code.
3. Secrets never in code, logs, tickets, chats, or the vault.
4. Every schema change is a reviewed, reversible migration.
5. Everything that runs in production is observable (logs, metrics, traces) and alertable.
6. Everything is reproducible from Git: infrastructure as code, config as code, docs as code.

## Definition of Done (every change)
- Code merged to `main` through a green pipeline (lint, static analysis, tests, security scans).
- Tests added or updated, including tenant-isolation tests for any new data access.
- Migrations forward-safe and rollback-tested.
- Feature behind a flag if user-facing and not yet complete.
- Logs/metrics/alerts added for new failure modes; dashboards updated.
- Docs updated in the same PR: ADR if a decision was made, API spec if an endpoint changed, runbook if ops changed, CHANGELOG entry.
- Turkish and English strings present for every user-facing text.
- Marketing note added or updated in `docs/marketing/` when the change has publishable value (ADR-0028).
- No new security, privacy or accessibility findings at High/Critical.
