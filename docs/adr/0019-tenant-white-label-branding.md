---
status: accepted
date: 2026-12-12
deciders: Claude (engineering authority delegated by the owner, Serhat Narin, 2026-12-12)
---

# ADR-0019: Tenant white-label branding

## Context and problem statement

The owner decided on 2026-12-12 that tenants (call centres) apply their own brand guidelines and use alotempo as a white-label product. Their agents, supervisors and (through WhatsApp, e-mail and voice prompts) their customers should see the tenant's brand, not ours.

White-labelling touches security (tenant-supplied files and domains), accessibility (tenant colours must still meet WCAG 2.2 AA), deliverability (e-mail from tenant domains), certificates, and the mobile apps. It must be designed in from Milestone 0, because adding it later means re-theming every screen and re-issuing every URL.

## Decision drivers

- No tenant-supplied code may run in our origin (no custom CSS or JavaScript): it would break CSP, enable XSS across sessions and make support impossible.
- WCAG 2.2 AA is a platform rule and cannot be broken by a tenant's palette.
- Brand data is tenant data: tenant-scoped, RLS-protected, audited, exported and deleted with the tenant.
- Zero manual steps per tenant for domains and certificates.

## Considered options

1. Free-form theming: tenant uploads CSS/HTML templates.
2. Structured brand kit (design tokens + assets) applied by the platform, plus managed custom hostnames.
3. Separate deployment per tenant.

## Decision outcome

Chosen option: **2, structured brand kit with managed custom hostnames.**

### Brand kit (per tenant, versioned, audited)
- **Design tokens:** primary/secondary/accent/neutral colours, radius, density, light and dark variants. The UI consumes them as CSS custom properties generated server-side from validated values only. Every colour pair is checked against WCAG 2.2 AA contrast (4.5:1 text, 3:1 UI components); failing palettes are rejected with a suggested accessible variant, never silently applied.
- **Assets:** logos (light/dark), mark, favicon, login background. Stored under the tenant storage prefix, malware-scanned, type-checked by content, size-limited; SVG is sanitised to a safe subset (no scripts, no external references, no `foreignObject`) or rasterised. Served through pre-signed or cache-keyed URLs per tenant.
- **Typography:** choose from a platform list of self-hosted, licence-cleared fonts, or upload WOFF2 with a licence attestation recorded in the audit log. No third-party font CDNs (privacy).
- **Copy:** product display name, support contacts, legal links, and tenant-editable strings for announcements, e-mails and widget text, always in both Turkish and English (and any further languages the tenant enables).
- **Voice:** IVR prompts and announcements use tenant-uploaded audio or a tenant-selected voice ID from configuration (ADR-0015); never hardcoded.
- **"Powered by alotempo" badge:** removable per plan through a feature flag.

### Domains and certificates
- Every tenant gets `{tenant-slug}.alotempo.com` by default.
- Tenants may add their own hostname (for example `agents.example.com`) through **Cloudflare for SaaS custom hostnames** on the alotempo zone: the tenant creates one CNAME, Cloudflare validates ownership and issues and renews the certificate, and the WAF/DDoS edge applies unchanged. Hostname lifecycle is driven by the platform API (create, verify, monitor, delete on off-boarding), never by hand.
- Host resolution maps hostname to tenant before authentication; sessions and cookies are scoped per hostname so a session on one tenant domain is never valid on another.
- Billing note: each custom hostname counts toward the Cloudflare for SaaS quota until deleted, including pending ones; pending hostnames are expired automatically.

### E-mail
- Default sender is a dedicated sending subdomain of alotempo.com (configured with SPF, DKIM, DMARC when e-mail goes live; the apex stays non-sending as hardened on 2026-12-12).
- Tenants may verify their own sending domain (DKIM + SPF + DMARC alignment checked by the platform) to send from their brand; until verified, mail goes from the default sender with the tenant's display name and reply-to.

### Apps
- Web (agent desktop, tenant admin, login, widgets): fully themed at runtime.
- Mobile: one alotempo app themed at runtime after the tenant is selected (by hostname or QR code). Per-tenant store listings (own app name and icon) are an Enterprise add-on built from the same codebase by a parameterised pipeline, decided by its own ADR when a tenant needs it.

### What stays alotempo-branded
- The Platform Console (SellTickets staff), legal processor documents, security.txt and the public sub-processor list.

### Consequences
- Good: tenants get their brand with no support tickets; no tenant code runs in our origin; accessibility and security rules hold for every tenant; certificates are automatic.
- Good: brand data follows tenancy rules (RLS, export, crypto-shredded deletion).
- Bad: tenants cannot apply arbitrary CSS; this is intentional and is stated in the product terms.
- Bad: custom hostnames add a per-hostname Cloudflare cost beyond the plan allowance; it is passed through in pricing.

## More information

- Cloudflare for SaaS quotas and billing: https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/quotas-and-billing/
- Related: ADR-0005 (tenancy), ADR-0009 (front end), ADR-0015 (AI and voice IDs as config), ADR-0017 (mobile).
