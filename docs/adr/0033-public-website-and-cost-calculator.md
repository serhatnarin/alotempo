---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner set the commercial markup
---

# ADR-0033: Public website stack and the customer cost calculator

## Context and problem statement

The owner wants a dynamic cost calculator on the public alotempo.com website so Omnipulse (tenant #1) can see what running its call centre on alotempo will cost: AI voice agent outbound calls, agent call minutes by destination, phone numbers, WhatsApp, call recording and the platform itself, priced on the safe side and with SellTickets' 10 % markup built in (owner, 2026-12-12). The public site does not exist yet (ADR-0028 notes the direction: original, premium, Apple-like in spirit, TR + EN, no third-party trackers). Two questions follow: what the website is built with, and how a public page can show prices that include the markup without exposing our vendor costs or the markup itself.

## Considered options

Website stack:
1. **Astro, static output, TypeScript strictest, no UI framework on the page** (plain TypeScript islands).
2. Next.js or another React meta-framework, reusing the app's React stack (ADR-0009).
3. Laravel Blade pages served by the product application.
4. Hand-written HTML with a bundler.

Keeping cost and markup private:
A. Ship vendor costs and the markup to the browser and compute prices there.
B. **Compute customer prices at build time and ship only those**; keep vendor costs and the markup in build-time data; produce a separate internal build for SellTickets.
C. A server-side pricing API.

## Decision outcome

**Option 1 with option B.**

- The site lives in `site/` as an Astro static site (pinned versions, lock file, Node 22). Static HTML is fast, cheap to host on Cloudflare at the edge, needs no server runtime to secure, and keeps the marketing site independent of the product application's release cycle. Interactivity is small TypeScript modules; no React runtime is shipped for a marketing page.
- Prices are **configuration as data** in `site/src/data/pricing/`: `vendor-rates.json` (vendor list prices in integer micro-units of USD, with the date checked and a source per price), `commercial.json` (markup in basis points, owner-set) and `defaults.json` (Omnipulse's inputs). Code holds no prices.
- `src/lib/pricing/ratecard.ts` derives the **customer rate card**: every vendor price × (1 + markup), rounded up per rate so a price never falls below cost plus markup. The public page serialises only that card, and the word "markup" never appears on it; the prices simply are the prices.
- `src/lib/pricing/engine.ts` is one pure function that turns a rate card and the inputs into a monthly breakdown. The same function runs on the cost card and on the customer card, so the internal margin view and the public price can never drift apart.
- `npm run build` produces the public site and then `scripts/assert-public-build.mjs` fails the build if an internal page, a cost card, the markup or any internal-only string is present in the output. `npm run build:internal` (environment flag) adds `/internal/{lang}/cost-model/` with cost, price and margin per line. The internal build is never deployed to the public site.
- "Safe side" means list prices from the current single carrier (Twilio, ADR-0032), not the cheaper wholesale plan; 80 % of calls to mobiles; half a minute added to every call for per-minute rounding; AI language-model cost estimated at about three times the expected token use; AWS Business Support+ included.
- CI job `site` runs the type check, the unit tests, the public build with its assertion, and the internal build on every push.

### Consequences

- Good: the page can be shown to Omnipulse now (private preview) and becomes part of alotempo.com without rework; prices change by editing data and re-running the build; costs and margin stay out of the public site by construction and by an automated check.
- Good: integer micro-units avoid floating-point drift on sub-cent carrier rates; totals are rounded to cents only for display.
- Bad: a second front-end toolchain next to the product's React stack (ADR-0009). Accepted: the marketing site has different needs (static, SEO, no runtime) and shares only brand assets, which are copied from `brand/` at build time.
- Bad: prices are a build-time snapshot. Vendor prices change; every change needs a data edit, a new `checkedOn` date and a rebuild. A scheduled price review is part of each release review (ADR-0028).
- Follow-ups: hosting and deployment of `site/` (Cloudflare, with a separate ADR when the site goes live); a wholesale-carrier scenario once Telnyx/DIDWW quotes exist; inbound and WhatsApp-calling prices when Omnipulse needs them.

## More information

- Price sources and dates: `site/src/data/pricing/vendor-rates.json`.
- Commercial terms: owner, 2026-12-12 ("add 10% markup for me"); open item 11 still covers plans, allowances and VAT.
- Related: ADR-0008 (TURN), ADR-0019 (self-hosted fonts), ADR-0028 (marketing notes), ADR-0029 (brand), ADR-0031 (AI voice agents), ADR-0032 (Twilio).
