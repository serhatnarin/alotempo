# Omnipulse Callcenter App: Project Rulebook (index)

Version 1.2 · 2026-12-13 (ADR-0046: server logs kept 1 year) · Owner: Serhat Narin
Supersedes: [the original draft](history/2026-12-12-original-draft.md), kept for history only.

Every human and AI contributor follows these rules. Where a rule says MUST, it is not optional.
A rule changes only through a new ADR (see 01) that updates the file and bumps the version below.

## Rule 0: Permanent solutions only (overrides everything else)
- No workarounds, hacks, temporary patches, "TODO later", disabled tests, suppressed warnings, or hardcoded values to get something working.
- Every change is the permanent, production-grade, enterprise-level solution: secure, tested, observable, documented, reversible.
- If the right solution is blocked (missing access, decision, budget, vendor), STOP and escalate the blocker with options and a recommendation. Do not ship a stopgap.
- If an incident forces an emergency mitigation, it MUST have an ADR, an owner, a dated removal ticket, and a follow-up permanent fix within one sprint.
- Prefer boring, proven, well-supported technology over novelty. Verify versions and vendor facts against current official docs before relying on them.

## Modules
| File | Covers |
|---|---|
| [00-principles.md](00-principles.md) | Product principles, non-negotiables, definition of done |
| [01-workflow.md](01-workflow.md) | Vault, Git, branching, commits, PRs, ADRs, docs-as-code |
| [02-architecture-tenancy.md](02-architecture-tenancy.md) | Multi-tenancy, data model, service boundaries, config |
| [03-security.md](03-security.md) | Identity, RBAC, secrets, encryption, audit, supply chain |
| [04-privacy-compliance.md](04-privacy-compliance.md) | GDPR/KVKK, processor role, consent, recording, retention |
| [05-telephony-audio.md](05-telephony-audio.md) | Cost-first voice, SIP/BYOC, WebRTC quality, agent desktop |
| [06-ai.md](06-ai.md) | Bedrock/ElevenLabs, config-driven models, RAG, AI safety |
| [07-stack-code.md](07-stack-code.md) | Stack versions, coding standards, migrations, API design |
| [08-testing.md](08-testing.md) | Test pyramid, mandatory suites, coverage gates |
| [09-delivery-operations.md](09-delivery-operations.md) | CI/CD, environments, observability, SLOs, DR, incidents |
| [10-i18n-ux.md](10-i18n-ux.md) | Turkish/English, metric units, formats, accessibility |
| [11-domain-brand.md](11-domain-brand.md) | Domain search and naming criteria |
| [90-open-items.md](90-open-items.md) | Decisions still needed from the owner |

## Precedence
Rule 0 > 03 Security > 04 Privacy > 02 Tenancy > everything else. When two rules conflict, the higher one wins and the conflict is logged in 90-open-items.md.
