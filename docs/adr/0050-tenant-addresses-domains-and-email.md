---
status: accepted
date: 2026-12-13
deciders: Serhat Narin (owner, 13 Dec 2026 21:18Z and 21:21Z); Claude (delegated engineering authority)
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

### 3. Domain resale through Cloudflare (accepted, owner 21:21Z)

- Domains are bought through the Cloudflare Registrar API (beta since April 2026): real-time availability and price check, then registration. Registrations are billable and non-refundable, so the shop always re-checks price and availability immediately before buying and needs the tenant's explicit order confirmation.
- Domains are registered in the SellTickets Cloudflare account that hosts alotempo (open item 10 recommends a dedicated account), with the tenant's own contact details passed as the registrant. SellTickets pays Cloudflare and invoices the tenant through the ledger and Zoho Books, at the price the owner sets (default cost plus 10 %, ADR-0033).
- The API does not yet do renewals, transfers or contact updates. Until it does, domains renew through Cloudflare auto-renew, alotempo tracks expiry and bills renewals ahead of time, and transfers out are handled by platform staff on request (with an audited runbook).
- Only the extensions the API supports are offered; the shop lists what the API returns. `.tr` is not sold (Turkish-accredited registrars only).
- Risk noted: Cloudflare's registration terms on reselling to third parties have not been confirmed in writing; the owner accepted the commercial risk. A purchased domain gets its DNS set up automatically for the platform address and, if ordered, for e-mail.

### 4. E-mail accounts: Google Workspace at cost (accepted, owner 21:21Z)

- Until SellTickets is a Google partner, SellTickets pays Google for each tenant's Workspace subscription and re-invoices the tenant at cost. The owner knows and accepts the risk (Google's terms, liability, account ownership).
- Each tenant still gets its own Workspace organisation on its own domain; alotempo guides the sign-up step by step and automates the DNS records (verification TXT, MX, SPF, DKIM, DMARC) on domains we host. Seat counts are recorded per tenant so the invoice matches Google's bill.
- After partner status, provisioning and billing move to the Workspace Reseller API, without changing what the tenant sees.
- We never hold tenants' mailbox passwords and never read their mail.

## Consequences

- Tenant creation (console, ops request) validates slugs against the rules above.
- New modules: custom domains (M1, needed for a branded Omnipulse address only if Omnipulse asks), domain shop and e-mail (M2), each behind a per-tenant feature flag.
- Sub-processor list gains Cloudflare Registrar and Google (Workspace).
- Open items 14 and 15 are decided (Cloudflare; SellTickets pays and bills at cost).
