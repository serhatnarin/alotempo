# Phase 0 Kickoff Prompt (v2, challenged and improved)

Date: 2026-12-12 · Owner: Serhat Narin · Status: in execution

## Part A. Challenge of the original prompt

What the original prompt got right: clear order of work, "no application code yet", a domain search with TR/EN pronounceability, and a broad architecture scope. What it missed or got wrong, and how v2 fixes it:

| # | Issue in the original | Why it matters | Fix in v2 |
|---|---|---|---|
| 1 | Ownership not stated ("a UAE company") | Contracts, DPA party, Cloudflare/AWS/GitHub accounts, trademark owner, Zoho Books org all hang off the legal owner. | SellTickets Ltd (UAE) builds, owns and publishes; Omnipulse Ltd is tenant #1, billed by SellTickets. |
| 2 | No platform-owner ("god admin") scope | The commercial engine (onboarding call centres, allowances, invoicing) was missing entirely. | Platform Console is a first-class module: tenant lifecycle, plans and allowances, wallet top-ups, usage rating, invoicing to Zoho Books, staff access audit. |
| 3 | Inbound/outbound/WhatsApp "all mix" not stated | Blended routing (one agent, many channels, capacity rules) drives the ACD design. | Omnichannel blended ACD with per-channel capacity, skills, queues and assignments managed in the tenant admin. |
| 4 | "Obsidian vault in Google Drive including where the repo sits" | A Git repo inside a Drive-synced folder gets corrupted (sync of `.git/`, lock files). | Two vaults: engineering vault = `docs/` inside the Git repo (cloned outside Drive); business vault = Drive "Callcenter" folder, linking to the repo. |
| 5 | PostgreSQL 17 hard-coded | Rulebook requires newest RDS + pgvector-supported major at kickoff. | Verify and pin the major by ADR (18 expected). |
| 6 | Forge assumed | Forge vs. full IaC is an open owner decision; Forge alone is not reproducible infra. | Architecture compares both and recommends; Terraform/OpenTofu for all infra regardless. |
| 7 | "Desktop softphone" | Rulebook is browser-first, zero-install. A desktop app is an extra attack surface and IT burden. | Browser WebRTC agent desktop first; signed thin desktop wrapper only by ADR if a measured need appears. |
| 8 | Native iOS/Android app in the same breath as MVP | Mobile VoIP needs CallKit/PushKit and ConnectionService, store reviews, MDM questions; large cost for an uncertain need. | Architecture gives the stack recommendation; roadmap places mobile after the web desktop is proven. |
| 9 | Türkiye regulation absent | Outbound commercial calls and WhatsApp marketing in Türkiye require İYS consent checks; telephony services touch BTK licensing; caller ID rules; KVKK VERBIS and cross-border transfer rules. | A Türkiye regulatory section with items to verify with counsel; İYS check built into outbound dialling and campaigns. |
| 10 | No non-functional targets, security, privacy, DR or cost model | "Enterprise-grade" is unverifiable without them. | Architecture must cover tenancy, security, privacy, SLOs, DR, observability and a unit-cost model per agent-hour and per minute. |
| 11 | No definition of done for Phase 0 | Nothing to approve against. | Explicit deliverables and acceptance criteria below. |
| 12 | Domain step: "connect to my Cloudflare" | Several Cloudflare accounts exist (personal, Omnipulse, others); none is SellTickets'. Buying is spending money. | Check availability read-only; purchase only on owner approval, into the account the owner chooses; trademark and handle checks before purchase. |
| 13 | AI vendors assumed EU-safe | ElevenLabs and Meta processing location and training terms must be verified; AI must be opt-in and disclosed. | Per-tenant AI with provider abstraction, EU processing verified, DPIA, cost caps, evals. |
| 14 | Built-in CRM unscoped | A CRM can swallow the roadmap. | "Simple CRM" = contacts, companies, interaction timeline, tags, custom fields, notes, dispositions; everything else via API/webhooks. |

## Part B. The kickoff prompt (v2)

> We are starting **Phase 0 (Foundation and Planning)** of an enterprise, multi-tenant cloud contact-centre SaaS: blended inbound and outbound voice, WhatsApp (messaging and calling), and opt-in conversational AI, for agents working remotely from anywhere.
>
> **Facts.** The product is built, owned and published by **SellTickets Ltd (UAE)**. **Omnipulse Ltd** is the first customer (tenant #1), invoiced by SellTickets. Market: Türkiye first, then global. The platform is a Data Processor; each tenant is the Controller. Standing rules: the rulebook in `/rules/` (Rule 0: permanent, enterprise-grade solutions only; no workarounds). Read it and project memory first. Do **not** write application code in Phase 0.
>
> **Product scope to plan for.**
> 1. *Tenant (call centre) workspace:* agents, teams, skills, queues, campaigns, assignments of agents to queues/channels/campaigns, blended ACD across voice and WhatsApp, supervisor live view with listen/whisper/barge, recordings and QA, reporting, simple CRM, REST API and webhooks, tenant AI settings.
> 2. *Platform Console ("god admin"), SellTickets only:* create and suspend tenants, plans, allowances (seats, minutes, WhatsApp conversations, AI usage), prepaid wallets and spend caps, usage rating, invoice generation synced to SellTickets' **Zoho Books** (one-way push of customers, invoices and payments; Zoho Books is the accounting system of record, the platform ledger is the usage system of record), audited, time-boxed staff access to tenants.
> 3. *Telephony:* self-hosted media and SIP edge, BYOC SIP trunks (Turkish licensed operators) plus wholesale routes, least-cost routing, number inventory, caller ID allocation and masking, recording with consent, emergency-call handling rules.
>
> **Deliverables, in order.**
> 1. **Domain shortlist.** Brainstorm short brandable `.com` names that read, spell and sound the same in Turkish and English (avoid q, w, x, c, ş, ç, ğ, ı and English-only spellings), check availability live via Cloudflare Registrar (read-only), and present the available names with top-3 recommendations, alternate TLDs, and the checks still required before purchase (TÜRKPATENT, EUIPO, USPTO, `.com.tr`, social handles, Arabic meaning). Never buy without explicit owner approval.
> 2. **Vault and repository structure.** Engineering vault inside the private GitHub repo (`docs/`, cloned outside Google Drive), business vault in the Drive "Callcenter" folder, `CLAUDE.md` plus modular rule files, ADR (MADR) layout, naming conventions, and how the two vaults link.
> 3. **Architecture plan (published artifact).** Context, containers and deployment views; tenancy and data model; AWS `eu-central-1` + Cloudflare topology; Forge vs. full IaC recommendation; telephony engine (FreeSWITCH vs. Asterisk recommendation, Kamailio, rtpengine, coturn), BYOC + wholesale + LCR, number masking, caller ID, listen/whisper/barge; WebRTC agent desktop and mobile strategy; WhatsApp Cloud API inbox and WhatsApp Business Calling; per-tenant AI (Bedrock for text, optional voice AI with ElevenLabs or Bedrock speech, provider abstraction); simple CRM, REST API and webhooks; Platform Console, billing ledger and Zoho Books sync; security, privacy, Türkiye regulation (İYS, BTK, KVKK), SLOs, DR, observability; unit-cost model; ADR backlog; risks and open decisions. Every vendor/version fact verified against current official sources and cited.
> 4. **Phased roadmap.** Milestones from foundations to MVP (Omnipulse live), Beta (second and third tenants), and Enterprise Scale, each with scope, exit criteria that can be tested, dependencies, and owner decisions required.
>
> **Ways of working.** Ask the owner only for decisions that are genuinely theirs, each with options and a recommendation; proceed on the recommendation while waiting where reversible. Record decisions as ADRs. Keep everything in the project files until the repo exists, then commit it.
>
> **Phase 0 is done when:** the domain is chosen (purchase approved or deferred), the vault/repo structure is accepted, the architecture plan is approved with its ADR backlog, the roadmap is approved, and every open item in `rules/90-open-items.md` has an owner decision or a dated plan.
