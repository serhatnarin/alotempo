---
status: accepted
date: 2026-12-12
deciders: Serhat Narin (owner), recorded by Claude
---

# ADR-0032: Twilio Elastic SIP Trunking as the initial carrier

## Context and problem statement

Omnipulse (tenant #1) calls Spanish-speaking countries in Europe and South America, GCC countries, English-speaking countries and Türkiye, about 200,000 to 280,000 minutes a month. Rulebook 05 calls for cost-first BYOC SIP with wholesale least-cost routing across several carriers. [carrier-selection.md](../architecture/carrier-selection.md) compared a single retail CPaaS with two wholesale carriers plus a Turkish-licensed operator.

## Considered options

1. Twilio Elastic SIP Trunking as the single carrier at launch.
2. Telnyx primary, DIDWW for least-cost routing and failover, a Turkish-licensed operator for Türkiye.
3. Defer the choice.

## Decision outcome

Option 1, by owner decision on 2026-12-12: "let's start with Twilio first, and later if the app is approved we can look for cheaper alternatives". The goal is one vendor and the fastest path to go-live; cheaper wholesale carriers are revisited once the product is approved.

To keep that later switch cheap, the media stack stays carrier-neutral:
- Carriers are configuration data per tenant and per route (Kamailio dispatcher and routing tables), never hardcoded; adding a carrier is a data change plus an IP/credential allow-list.
- Twilio connects as a plain SIP trunk (SIP over TLS, SRTP, credential and IP ACL authentication). We use no Twilio-only call-control APIs (TwiML, Programmable Voice) for core calling.
- Least-cost routing and quality scoring are built from day one with a single route per destination, so a second carrier only adds rows.
- Per-call cost and quality telemetry are recorded per carrier so the later comparison uses real data.

## Consequences

- Good: one contract and one onboarding; global coverage; local numbers in Spain, Mexico, Colombia, UK and US.
- Bad: about 0.13 USD per minute blended at list prices (about 31,000 USD a month at 240,000 minutes) versus an estimated 0.04 to 0.06 with wholesale routing.
- Bad: Twilio offers no voice-enabled Turkish numbers. Calls to Türkiye show a foreign caller ID and cost about 0.28 USD per minute to mobiles. A Turkish-licensed operator remains the fix when Türkiye volume matters.
- Neutral: GCC calls show a foreign or overstamped caller ID with any foreign carrier; Spanish numbers need a local address, and in-scope Spanish commercial calls need 400 numbers from 17 October 2026.
- Follow-up: the owner creates the Twilio account in the name of SellTickets Ltd (account creation and billing are the owner's); its API credentials go into AWS Secrets Manager, never into code or chat. Revisit this ADR when the app is approved or when monthly carrier spend passes an owner-set threshold.
