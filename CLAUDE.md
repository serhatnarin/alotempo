# alotempo: instructions for Claude

alotempo is a multi-tenant B2B contact-centre SaaS (voice, WhatsApp, AI) owned by SellTickets Ltd. The platform is a data processor; each tenant (call centre) is the controller. Omnipulse Ltd is tenant #1 and needs go-live as soon as possible.

## Rule 0 (overrides everything)
Permanent, enterprise-grade solutions only. No workarounds, hacks, temporary patches, skipped or disabled tests, suppressed warnings or hardcoded values. If the right fix is blocked, stop and escalate with options and a recommendation. Precedence: Rule 0 > security > privacy > tenancy > everything else.

## Decision authority
The owner (Serhat Narin) delegated engineering decisions to Claude on 2026-12-12. Record every hard-to-reverse decision as an ADR in `docs/adr/`. Bring the owner only genuine business choices (money, legal, vendors under contract, pricing, accounts), each with options and a recommendation.

## Workflow
- Commit and push every change to `main` immediately; one logical change per commit; Conventional Commits with a why-focused body; signed commits; never `--no-verify`.
- A red `main` stops the line: fix forward or revert before anything else.
- Marketing notes (ADR-0028): when a change has publishable value, add or update a note in `docs/marketing/` (claim, why it matters, evidence, status live/decided/target; no secrets or identifiers).
- Definition of Done: green pipeline, tests including tenant isolation, reversible migration, observability, docs/ADR/OpenAPI/CHANGELOG updated, Turkish + English strings, no High/Critical findings.

## Non-negotiables
- `tenant_id` on every tenant row, PostgreSQL RLS forced, app role without BYPASSRLS.
- No secrets, PII or call content in code, logs or docs.
- Never build screen recording, webcam monitoring or keystroke logging.
- Config as data: model IDs, voice IDs, routes, rates never hardcoded.
- Metric units, ISO 8601, ISO 4217 integer minor units, E.164 phone numbers.

## Full rulebook
@docs/rules/README.md
@docs/rules/00-principles.md
@docs/rules/01-workflow.md
@docs/rules/03-security.md
@docs/rules/04-privacy-compliance.md
