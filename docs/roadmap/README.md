# Roadmap

Last reviewed: 2026-12-13. Visual version for the owner: the "alotempo roadmap" artifact (link in the project chat).
Original plan (12 Dec): [Call center platform: phased delivery roadmap](https://claude.ai/artifact/6AjmtBrrWdoQVJ7fWAqQtu).

## Milestones

| Milestone | Outcome | Gate | Status (13 Dec) |
| --- | --- | --- | --- |
| M0 Foundations | Accounts, repo, CI, Terraform baseline, tenancy core, identity, voice lab | Staging rebuilt from code; test call with MOS ≥ 4.0; isolation harness passes | Nearly done. Test call through our own media plane still open. |
| M1 MVP | Omnipulse live on voice; console, ledger, Zoho Books invoices | Two-week pilot at SLO; invoice equals ledger | In progress. Web app live in staging and production; media plane and call control built but not deployed; ledger not started. |
| M2 Beta and GA | WhatsApp messaging and calling, wholesale routes, BYOC carriers, domain and e-mail shop, API and webhooks, AI text assist, SSO | Three tenants live; external pen test passed | Not started. BYOC moved in from "later" (13 Dec). |
| M3 Enterprise scale | Voice AI at scale, mobile apps, global TURN, predictive dialler, WFM, ISO 27001/SOC 2 | 500 concurrent agents at SLO; certification | Voice AI pilot started early (see below). |

## Done

- **Foundations:** AWS organisation (eu-central-1), Terraform for every stack, CI on every push, gated production release pipeline with owner approval (ADR-0023), permission contract simulation, Identity Center sign-in for people.
- **Web app (staging and production):** sign-in, tenant isolation with forced RLS, tamper-evident audit log (ADR-0037), roles and permissions (ADR-0038), people and invitations (ADR-0039), e-mail via SES (ADR-0040, sandbox), agent desk with browser phone, calling settings, calls page, wrap-up notes (ADR-0044).
- **Production:** first release 29c7255f applied on 13 Dec; `/up` healthy. Database master moved to IAM token sign-in (ADR-0049).
- **Staff console (ADR-0048):** platform staff sign in through Identity Center SAML; tenant directory, create tenant, invite first owner, all audited.
- **Operations requests (ADR-0047):** reviewed one-off tasks (for example tenant provisioning) run from Git.
- **Media plane and call control:** Kamailio, rtpengine and FreeSWITCH images and the call-control service are built and tested in CI.
- **Public website:** cost calculator live at alotempo.com (ADR-0033, ADR-0045), à-la-carte with the 10 % markup built in.
- **Brand:** logo, typography and brand bundle (ADR-0029).
- **Logs kept one year** (ADR-0046).

## What changed along the way

- **Carriers.** The plan was Twilio first. Twilio is still waiting for compliance approval and Vonage locked the account, so Telnyx became the working carrier for tests and is the likely long-term carrier (cheaper). Telnyx calls to Turkish mobiles are intermittently silent (Telnyx's Turkish vendor returns no audio; support ticket open). Interim option for Türkiye is DIDWW; a Turkish licensed operator (Netgsm, Verimor, Bulutfon) needs a Turkish company to hold the account. Carrier ADR waits for the owner's confirmation; the design stays carrier-agnostic.
- **BYOC carriers as a tenant feature.** Tenants will be able to connect their own local carrier (SIP trunk credentials or carrier API keys), stored encrypted per tenant and paid by the tenant directly. Planned for M2, pulled earlier if a tenant needs it.
- **AI voice pilot started early.** Outbound AI agents run on ElevenLabs through the Telnyx number: Elif (Turkish, dental tourism), Alina (Russian) and Layla (Glambils fashion, Turkish/English/Arabic). Calls work end to end; dates, silence handling and tone were tuned from real calls. Long-term design: ADR-0031 (EU environment, our own "brain"); Enterprise quote e-mail is ready to send now that the website is live.
- **Second tenant candidate.** Glambils (Dubai) could become tenant #2. A UAE caller number needs du or e& plus TDRA telemarketing approval; no self-serve option exists.
- **Russia route parked** (licensing and sanctions questions).
- **Tenant addresses decided (13 Dec, ADR-0050).** Every call centre gets `<slug>.alotempo.com`. Tenants can connect their own domain with a guided, checked setup, and later buy domains and Google Workspace e-mail through us (at cost until SellTickets becomes a Google partner).
- **Database sign-in.** PostgreSQL 16+ role rules forced the master onto IAM sign-in (ADR-0049).

## Next (in order)

1. Deploy the media plane and call control to staging, then make the first agent call through our own stack (M0 gate).
2. Console host and Omnipulse tenant in production (needs the tenant address decision and the Identity Center app).
3. Carrier connection for Omnipulse's real traffic (Telnyx, plus a working Türkiye route).
4. TURN relays and call quality telemetry.
5. Call recording with announcement and consent.
6. Wallet, ledger and Zoho Books invoices (M1 gate).
7. BYOC carrier trunks per tenant.
8. Own-domain wizard (connect a domain the tenant owns), then the domain shop and Google Workspace e-mail (M2).
9. Omnipulse CRM integration for AI call results (other thread).

## Waiting on the owner

- SES production access request in AWS.
- Telnyx Turkish route fix (ticket) or DIDWW / Turkish entity choice.
- Data Processing Agreement with Omnipulse.
- ElevenLabs Enterprise quote e-mail (ready to send).
- Registrar for domain sales, and how Google Workspace is billed before partner status (open items 14 and 15).
