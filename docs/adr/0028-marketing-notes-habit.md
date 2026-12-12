---
status: accepted
date: 2026-12-12
deciders: Serhat Narin (owner, SellTickets Ltd); recorded by Claude under delegated engineering authority
---

# ADR-0028: Capture publishable marketing notes during development

## Context and problem statement

alotempo will need a public marketing website (alotempo.com) before general availability. The strongest material for it (EU-only hosting, zero-inbound web entry, immutable audit logs, agent-dignity rules, audio targets, white-label branding) is decided and built every day in this repository, then forgotten by the time a site is written. Reconstructing it later from ADRs and commits is slow and loses the "why it matters to a call centre" framing that is obvious at the moment of the decision.

On 2026-12-12 the owner asked for a standing rule: during all development, take notes on anything worth publishing on the public site, so content piles up for it. The owner also set the direction for the site itself: a premium, original design in an Apple-like spirit (restraint, large type, one idea per section, product-first imagery), with imagery generated through ElevenLabs. The site build is a later milestone.

The rulebook changes only through an ADR (rulebook 01), so the habit is recorded here.

## Considered options

1. No rule; write marketing content when the site is built.
2. Keep notes in the Google Drive "Callcenter" business vault.
3. Keep notes in the repository under `docs/marketing/`, updated in the same commit as the change that earns them, governed by the rulebook.

## Decision outcome

Chosen option: **3**.

- **Where:** `docs/marketing/` in this repository (part of the `docs/` Obsidian vault). Notes are grouped by theme (see `docs/marketing/README.md`); competitor and inspiration research lives in `docs/marketing/research/`.
- **When:** whenever a change adds or proves something a prospective tenant would care about (a feature, a security or compliance strength, an audio-quality result, an architecture benefit, a differentiator), the same commit, or the next commit, adds or updates a note. The Definition of Done (rulebook 00) gains this line; "nothing publishable" is an acceptable outcome and needs no note.
- **What a note holds:** a plain-language claim, why it matters to a call centre, the evidence in the repo (ADR, runbook, test, metric), and a status that keeps the site honest:
  - `live`: built and running; may be published as fact.
  - `decided`: decided by ADR, not yet in production; may be published only as roadmap or "by design".
  - `target`: an engineering objective (for example MOS ≥ 4.0); publish only with measured results, never as a guarantee.
- **What a note never holds:** secrets, credentials, account or resource identifiers, internal hostnames, tenant names or data, personal data, call content, unannounced customer names, or anything a tenant has not approved for publication. No security detail that would help an attacker (for example exact role names, trust conditions or scanner exceptions). Rulebook 03 and 04 take precedence over marketing.
- **Language:** English source with a Turkish draft for every headline claim (rulebook 10); final copy is edited by a person before publication.
- **Originality:** competitor sites are studied for structure and themes only; their text, claims, imagery and layouts are never copied. The future site is an original design inspired by Apple's restraint, not a recreation of apple.com or any other site.
- **Imagery:** generated later with ElevenLabs image models through the owner's account. Prompts are kept in `docs/marketing/` as text; no image depicts a real, identifiable person or a real tenant's brand, and AI-generated imagery is not presented as photography of real staff or premises.

### Consequences

- Good: content accumulates at the cost of a few lines per relevant change, with evidence links, so the site can be written in days rather than weeks.
- Good: the status field prevents over-claiming (consumer-protection and B2B contract risk) and keeps sales, legal and engineering aligned.
- Good: notes are reviewed through the same Git history as the work they describe.
- Bad: a small, recurring documentation cost on feature work.
- Bad: notes can drift from reality; each release review checks that `live` claims still hold.

## More information

- Rulebook: [00-principles.md](../rules/00-principles.md) (Definition of Done), [01-workflow.md](../rules/01-workflow.md) (Marketing notes).
- Notes: [docs/marketing/README.md](../marketing/README.md).
