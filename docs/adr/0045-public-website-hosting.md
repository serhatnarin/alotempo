---
status: accepted
date: 2026-12-13
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12; owner asked on 2026-12-12 to publish the calculator on alotempo.com and gave a general go-ahead for enterprise-level judgement calls)
---

# ADR-0045: Hosting and releasing the public alotempo.com website

## Context and problem statement

ADR-0033 built the public site (`site/`, static Astro) and left hosting for a follow-up ADR. On 2026-12-12 the owner asked for the à-la-carte cost calculator to be published on alotempo.com so Omnipulse can use it, and ruled that the infrastructure suppliers behind alotempo are SellTickets Ltd commercial secrets that public pages must never name. The zone alotempo.com is on Cloudflare (ADR-0025) in the owner's "Omnipulse" account; the apex has no web record yet. The product application runs on AWS behind Cloudflare Tunnel (`app.`, `staging.`).

## Decision drivers

- Static output, no server runtime to secure or patch; global edge delivery; zero-downtime releases with instant rollback.
- Same verified artefact goes live (rulebook 09); no manual uploads.
- Strict security headers (CSP without `unsafe-inline`, HSTS, no framing), TLS from the zone's allowed CAs (CAA).
- Public build must never contain internal pricing or supplier names, checked again at deploy time.
- Cost: free or near-free for a marketing site.

## Considered options

1. **Cloudflare Workers static assets (assets-only Worker, custom domain on the apex), deployed by CI with Wrangler.**
2. Cloudflare Pages. Cloudflare now steers new static sites to Workers static assets; Pages receives no new features.
3. S3 + CloudFront in the AWS organization. Adds a second CDN in front of Cloudflare, more IAM and Terraform for a static brochure site, and the SCP limits the alotempo OU to eu-central-1 while CloudFront certificates live in us-east-1.
4. Serve the pages from the product application on ECS. Couples marketing releases to the product release path and puts public marketing traffic on the production cluster.

## Decision outcome

**Option 1.**

- `site/wrangler.jsonc` declares Worker `alotempo-website` (no code, assets only), custom domain `alotempo.com`, `workers.dev` and preview URLs off, trailing-slash HTML handling and a bilingual 404 page. `www` is not served yet; it gets a redirect to the apex when the full site launches.
- `public/_headers` sets Content-Security-Policy (`default-src 'none'`, self only, `frame-ancestors 'none'`, `form-action 'none'`), HSTS for two years with subdomains (no preload yet), nosniff, strict referrer policy, Permissions-Policy, COOP/CORP and immutable caching for hashed `/_astro/` files. `astro.config.mjs` forces stylesheets into files so the CSP needs no `unsafe-inline`.
- `public/_redirects` sends `/`, `/en/` and `/tr/` to the calculator until the home page exists.
- CI: the `site` job builds and asserts the public build, then uploads `site/dist` as the artefact (main only). Job `site-deploy` (needs `site`, `hooks`, `secrets-history`) downloads that artefact, re-runs `assert-public-build.mjs`, loads the Cloudflare token from AWS Secrets Manager through the keyless OIDC role, runs `wrangler deploy` (pinned devDependency) and smoke-tests both languages for 200, CSP and HSTS, and the internal cost model for 404. One deploy at a time (`concurrency`).
- The internal cost model (`npm run build:internal`) is never deployed; it is shared only as private previews.
- Token: the existing `alotempo-ci` account token gains Workers Scripts Write (Omnipulse account) and Workers Routes Write (alotempo.com zone). Its secret value is unchanged, so nothing new is stored. A separate deploy-only token would be marginally tighter but needs a new secret written to Secrets Manager by a human, and Workers Scripts Write cannot be scoped to one Worker either way.

### Consequences

- Good: a push to `main` that passes CI publishes the site in about a minute; rollback is `wrangler rollback` or `git revert` and push; Cloudflare versions every deploy.
- Good: no server code, no cookies, no third-party scripts; the calculator keeps the visitor's order in their own browser only.
- Bad: the CI token can now change any Worker in the Omnipulse Cloudflare account, which also hosts Omnipulse's CRM and website Workers. Mitigation: the token stays in Secrets Manager, is used only by main-branch CI jobs through OIDC, and expires 2027-12-12. Follow-up (open item 1, owning company): move alotempo to its own Cloudflare account, where the token's reach is alotempo only.
- Neutral: Cloudflare is a supplier and is not named on public pages (owner rule); it appears in the DPA sub-processor list for tenants (rulebook 04).

## Rollback

`npx wrangler rollback` (in `site/`, with the CI token) restores the previous version; to take the site down, delete the custom domain in the Worker, which removes the apex record.
