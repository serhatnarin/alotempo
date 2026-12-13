# Marketing notes · Pazarlama notları

Content for the future public website alotempo.com, collected during development (rule: [ADR-0028](../adr/0028-marketing-notes-habit.md), rulebook [01](../rules/01-workflow.md)).

Gelecekteki alotempo.com tanıtım sitesi için geliştirme sırasında biriktirilen içerik. Kaynak dil İngilizcedir; her ana mesajın Türkçe taslağı da yazılır. Yayından önce bir editör son metni düzenler.

## Structure · Yapı

| Folder | Holds |
| --- | --- |
| [notes/](notes/) | One file per theme. Each note is a publishable claim with evidence and status. |
| [research/](research/) | Inspiration research (competitor and reference sites). Structure and themes only, never copied text. First review: [CX outsourcer websites, 2026-12-12](research/2026-12-12-cx-outsourcer-websites.md). |
| [imagery/](imagery/) | Art direction and image prompts for ElevenLabs generation (text only until the site build). |

Themes: [security and trust](notes/security-and-trust.md) · [privacy and EU data residency](notes/privacy-and-data-residency.md) · [agent experience and dignity](notes/agent-experience.md) · [voice quality and channels](notes/voice-and-channels.md) · [white label and tenant control](notes/white-label.md) · [reliability and operations](notes/reliability-and-operations.md) · [AI](notes/ai.md) · [brand and design](notes/brand-and-design.md) · [pricing and transparency](notes/pricing-and-transparency.md)

## How to write a note · Not nasıl yazılır

Add a block to the theme file (create a new theme file if none fits):

```markdown
### Short headline claim (EN)
TR: Kısa başlık iddiası
- Status: live | decided | target
- Why it matters: one sentence from the call centre's point of view.
- Evidence: ADR-00NN, runbook, test or metric link.
- Since: YYYY-MM-DD
```

## Status · Durum

| Status | Meaning | May be published as |
| --- | --- | --- |
| `live` | Built and running in production infrastructure. | Fact. |
| `decided` | Decided by ADR, not yet serving customers. | "By design" or roadmap only. |
| `target` | Engineering objective. | Only alongside measured results; never as a guarantee. |

Each release review re-checks every `live` claim and promotes `decided` claims that have shipped.

## Never in a note · Asla yazılmaz

Secrets or credentials; account, resource or role identifiers; internal hostnames; tenant names or data; personal data; call content; customer names without written approval; scanner exceptions or any detail that helps an attacker. Rulebook 03 (security) and 04 (privacy) override marketing.

Infrastructure and service suppliers (cloud, carriers, voice and AI vendors, messaging and network providers) are SellTickets Ltd commercial secrets (owner, 2026-12-12): a publishable claim describes what alotempo does ("hosted in the EU across two data centres", "industry security benchmarks"), never who supplies it, and never names a hosting region that identifies the supplier. Notes may cite internal evidence (ADRs) that names suppliers; the published wording must not. The public site build enforces this (`site/scripts/assert-public-build.mjs`). The legally required sub-processor list (rulebook 04) is shared with tenants under the DPA, not on marketing pages.

## Site direction · Site yönü

- Original, premium design in an Apple-like spirit: restraint, large confident type, one idea per screen, generous white space, product-first visuals, short sentences. Not a recreation of apple.com or of any competitor.
- Imagery generated with ElevenLabs later (see [imagery/](imagery/)). No real, identifiable people; AI imagery is never presented as photographs of real staff or sites.
- Turkish and English from launch (rulebook 10), WCAG 2.2 AA, no third-party trackers without consent.
