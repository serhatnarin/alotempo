# Step 2 · Vault and repository structure

Status: proposed 2026-12-12 · becomes ADR-0001 (repository and documentation layout) once accepted.

## 1. Two vaults, one source of truth each

| | Engineering vault | Business vault |
|---|---|---|
| Where | `docs/` inside the private GitHub repo | Google Drive `01-Projects/Callcenter` (already exists, empty) |
| Local path on the Mac | `~/Developer/<repo>/docs` (your existing code folder, next to `omnipulse-crm`) | `~/My Drive/01-Projects/Callcenter` |
| Opened in Obsidian as | Vault "<Brand> Engineering" | Vault "<Brand> Business" |
| Holds | Rules, ADRs, architecture, specs, API contract, runbooks, threat models, DPIA drafts, roadmap | Strategy, pricing, customer notes (Omnipulse), contracts and signed PDFs, vendor/carrier quotes, trademark filings, brand assets, meeting notes |
| Versioning | Git (signed commits, history, CI checks) | Drive version history |
| Who changes it | Engineers and Claude, through commits to `main` | Owner and business staff |

Why not one vault: a Git repo inside a Drive-synced folder gets corrupted (Drive syncs `.git/` objects and lock files mid-write), and signed PDFs, quotes and contracts do not belong in a code repository. The vaults link to each other by URL, never by copying.

## 2. Repository

- **Name:** the chosen brand (for example `alorota`), created once the domain is chosen. **Owner:** a GitHub organisation for SellTickets (recommended; see decision 2), private, with branch protection on `main` for signed commits and no force-push, secret scanning and push protection, Dependabot, CodeQL.
- **Shape:** one monorepo, because the API contract, web app, media configs and infrastructure change together and one CI pipeline can prove them together. Native mobile apps get their own repo later (different toolchains and release cadence), sharing the OpenAPI contract.

```
<repo>/
├── CLAUDE.md                     # short: what this is, how to work, imports docs/rules
├── README.md                     # setup in 5 commands, links to docs/Home.md
├── CHANGELOG.md                  # generated from Conventional Commits
├── .claude/
│   ├── settings.json             # shared permissions, hooks (no secrets)
│   └── commands/                 # repeatable workflows (new-adr, new-module, release)
├── .github/
│   ├── workflows/                # ci.yml, security.yml, docs.yml, deploy-*.yml
│   ├── CODEOWNERS                # security/, billing/, telephony/, migrations/, infra/
│   └── dependabot.yml
├── .githooks/                    # pre-commit, commit-msg, pre-push (installed by `make setup`)
├── app/                          # Laravel 13 application
│   └── Modules/                  # bounded contexts, one folder each, each with its own CLAUDE.md
│       ├── Identity/  Tenancy/  PlatformConsole/  Billing/  Telephony/
│       ├── Routing/   AgentDesktop/  Messaging/  Recording/  Quality/
│       ├── Crm/       Ai/  Reporting/  Integrations/  Audit/
├── resources/js/                 # TypeScript front end (agent desktop, tenant admin, console)
├── lang/{tr,en}/                 # all UI strings, ICU format
├── database/                     # migrations (expand/migrate/contract), factories, RLS policies
├── tests/                        # Unit, Feature, Isolation, Billing, Rbac, Contract, E2E
├── services/                     # real-time media, deployed separately from the PHP app
│   ├── sip-edge/                 # Kamailio config + tests
│   ├── media/                    # FreeSWITCH (or Asterisk, per ADR) config, dialplans as code
│   ├── rtp/                      # rtpengine config
│   ├── turn/                     # coturn config
│   └── sip-tests/                # SIPp scenarios, packet-loss and TURN-only tests
├── infra/
│   ├── terraform/                # modules/ + envs/{staging,production}; AWS + Cloudflare
│   └── docker/                   # local dev and image definitions
├── prompts/                      # versioned AI prompts (TR + EN) and eval datasets
├── docs/                         # ENGINEERING VAULT (see below)
└── Makefile                      # setup, test, lint, docs-check
```

## 3. Engineering vault (`docs/`)

```
docs/
├── Home.md                       # map of content: start here
├── .obsidian/                    # committed: app.json, core-plugins, templates config
│                                 # ignored: workspace*.json, cache, plugins' data
├── _templates/                   # adr.md (MADR), spec.md, runbook.md, threat-model.md, dpia.md
├── rules/                        # THE rulebook (00–11, 90). Single source of truth.
├── adr/
│   ├── README.md                 # auto-generated index (CI)
│   └── 0001-repository-and-documentation-layout.md ...
├── architecture/
│   ├── overview.md               # C4 context + containers (Mermaid)
│   ├── tenancy.md  data-model.md  telephony.md  messaging.md  ai.md
│   ├── billing-and-zoho.md  security.md  deployment.md  observability.md
│   └── diagrams/                 # .mmd sources + exported .svg
├── specs/                        # one per module/feature: problem, scope, acceptance criteria
│   ├── platform-console/  tenant-admin/  agent-desktop/  routing/ ...
├── api/
│   ├── openapi.yaml              # the REST contract (OpenAPI 3.1), validated in CI
│   └── webhooks.md               # event catalogue, signing, retries
├── runbooks/                     # one per alert, linked from the alert
├── security/                     # threat models, pen-test reports (redacted), SBOM policy
├── privacy/                      # RoPA, DPIA drafts, sub-processor list, retention matrix
├── compliance/                   # İYS, BTK, KVKK/VERBIS, GDPR mapping, ISO 27001 controls
├── roadmap/                      # phases, milestones, exit criteria
├── glossary.md                   # TR ↔ EN domain terms (santral, kuyruk, çağrı, ...)
└── business-context.md           # links into the Drive business vault (no confidential content)
```

Conventions: kebab-case file names; ADRs `NNNN-title.md`, immutable once accepted, superseded by new ADRs; ISO 8601 dates; diagrams as Mermaid (renders in GitHub and Obsidian); English for docs, TR + EN for anything customer-facing; no secrets, personal data or customer content ever.

CI for docs (`docs.yml`): markdownlint, internal link check, ADR index regeneration, OpenAPI lint, a check that `CLAUDE.md` imports resolve.

## 4. `CLAUDE.md` and modular rules

- One source: the rulebook lives only in `docs/rules/`. Nothing is copied.
- Root `CLAUDE.md` (≤ 150 lines): product in three sentences, Rule 0, how to run/test/lint, commit rules, then imports such as `@docs/rules/README.md` and the module rules that apply everywhere (00, 01, 03, 04).
- Nested `CLAUDE.md` files load only where they matter: `app/Modules/Billing/CLAUDE.md` (ledger and money rules, imports `@docs/rules/02-architecture-tenancy.md`), `services/CLAUDE.md` (imports 05), `app/Modules/Ai/CLAUDE.md` and `prompts/CLAUDE.md` (import 06), `infra/CLAUDE.md` (imports 09), `lang/CLAUDE.md` (imports 10).
- The Claude project instructions stay the condensed version (`rules/PROJECT-INSTRUCTIONS.md`); when a rule changes by ADR, both are updated in the same commit.
- `.claude/settings.json` (shared, committed) holds hooks such as running Pint and PHPStan after edits; personal `settings.local.json` is git-ignored.

## 5. Business vault (Google Drive `01-Projects/Callcenter`)

```
Callcenter/
├── 00-Home.md                    # map of content + link to repo and engineering vault
├── 01-Strategy/                  # vision, positioning, market (Türkiye → global), competitors
├── 02-Product/                   # feature requests, customer feedback (links to repo specs)
├── 03-Customers/
│   └── Omnipulse Ltd/            # requirements, onboarding plan, contacts, meeting notes
├── 04-Commercial/                # plans, pricing, allowances, rate cards, quotes
├── 05-Legal/                     # MSA, DPA, ToS, privacy notice, trademark, licences (signed PDFs)
├── 06-Vendors/                   # carriers, AWS, Meta, ElevenLabs: quotes, contracts, contacts
├── 07-Finance/                   # budgets, unit economics; invoices live in Zoho Books, linked
├── 08-Brand/                     # name, logo, domain records
├── 09-Meetings/                  # YYYY-MM-DD-topic.md
├── _templates/
└── 99-Archive/
```

## 6. Move of current project files
When the repo exists: `rules/` → `docs/rules/`, `phase0/02-vault-and-repo-structure.md` → ADR-0001, architecture plan → `docs/architecture/`, roadmap → `docs/roadmap/`, all in separate commits. `context.md` goes to `docs/rules/history/` as the original draft.

## Decisions for the owner
1. Accept this layout (recommended).
2. GitHub owner: create a **SellTickets GitHub organisation** now and put the repo there (recommended, since ownership is decided and transfer later re-wires CI secrets, apps and links), or keep it under `serhatnarin` and transfer later.
3. Repo name = the chosen brand (follows the domain decision).
