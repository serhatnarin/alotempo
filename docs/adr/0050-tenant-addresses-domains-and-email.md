---
status: accepted (addresses and custom domains); proposed (domain and e-mail resale vendors)
date: 2026-12-13
deciders: Serhat Narin (owner, 13 Dec 2026 21:18Z); Claude (delegated engineering authority)
---

# ADR-0050: Tenant web addresses, own domains, and domain and e-mail resale

## Context and problem statement

Each call centre (tenant) needs a web address for its agents and admins. The owner decided on 13 Dec 2026 that every tenant gets a subdomain of alotempo.com (for example `omnipulse.alotempo.com`). In tenant admin, a tenant can also connect a domain it already owns, or buy one through us, with step-by-step guidance and automatic checks, the way Google Workspace guides domain verification and the way SellTickets does it for its own tenants. SellTickets will also sell domains and e-mail accounts: Google Workspace at cost for now, until SellTickets has enough seats to qualify as a Google partner.

The decision card of 13 Dec 12:18Z offered a paid certificate add-on for nested staging addresses. The owner chose the subdomain format without approving that purchase, so staging uses the no-cost format.

## Decision outcome

### 1. Platform addresses (accepted)

- Production: `<slug>.alotempo.com`. Staging: `<slug>-staging.alotempo.com`. Both are covered by the zone's free certificate (one wildcard level).
- The slug is the tenant's public handle: lowercase ASCII letters, digits and single hyphens, 3 to 40 characters, never ending in `-staging`, and never a reserved name. Reserved names live in config, not code: at least `app`, `admin`, `api`, `www`, `mail`, `notify`, `staging`, `status`, `sip`, `turn`, `media`, `docs`, `help`, `support`, `billing` and every brand or vendor name we use.
- Every request resolves its tenant from the host (`IdentifyTenant`). An unknown host returns 404; sessions stay host-only.
- A slug can be renamed only by platform staff; the old address redirects for 90 days and is then released.

### 2. A tenant's own domain (accepted)

- Implemented with Cloudflare for SaaS custom hostnames on the alotempo.com zone. Free, Pro and Business plans include 100 custom hostnames, then 0.10 USD a month each (Cloudflare docs, checked 13 Dec 2026). That cost goes into the cost model, with the 10 % markup (ADR-0033).
- The tenant picks a hostname (for example `calls.example.com`). The wizard shows the exact DNS records (a CNAME to our fallback host, plus the ownership TXT record), checks them on a schedule and on demand, explains any mismatch in plain words, and shows certificate status until the address is live.
- Ownership verification is mandatory before we serve the hostname. Removing a domain detaches it at Cloudflare and keeps the platform address working.
- Every step is audited in the tenant's audit log. Custom hostnames are tenant-scoped rows under forced RLS.
- The platform subdomain always stays available as a fallback and for support.

### 3. Domain resale (proposed: vendor is an owner choice)

- Cloudflare Registrar registers domains only into the account that pays for them, so it cannot sell domains to tenants. Resale needs a registrar reseller API (candidates: OpenSRS, Openprovider, ResellerClub, Namecheap, or whichever registrar SellTickets already uses for selltickets.net).
- The tenant is the registrant of its domain (contact data it enters, consent to the registry terms). SellTickets pays the registrar and invoices the tenant through the ledger and Zoho Books.
- A purchased domain gets its DNS set up automatically for the platform address and, if ordered, for e-mail.
- `.tr` domains are sold only by Turkish-accredited registrars (TRABIS). They need a separate vendor or are left out at first.
- Prices follow the cost-plus-10 % rule unless the owner sets otherwise.

### 4. E-mail accounts: Google Workspace (proposed: billing model needs owner and legal check)

- Until SellTickets is a Google partner, it cannot use the Workspace Reseller API. In that phase, the tenant gets its own Workspace organisation on its own domain. alotempo guides the sign-up step by step and automates the DNS records (verification TXT, MX, SPF, DKIM, DMARC) on domains we host. The open question is who is Google's billed customer: the tenant directly, or SellTickets on the tenant's behalf at cost. This needs the owner's decision and a check of Google's terms.
- After partner status, provisioning and billing move to the Reseller API, without changing what the tenant sees.
- We never hold tenants' mailbox passwords and never read their mail.

## Consequences

- Tenant creation (console, ops request) validates slugs against the rules above.
- New modules: custom domains (M1, needed for a branded Omnipulse address only if Omnipulse asks), domain shop and e-mail (M2), each behind a per-tenant feature flag.
- Sub-processor list gains the registrar vendor and, while we bill Workspace, Google.
- Open items 14 and 15 track the two owner choices.
