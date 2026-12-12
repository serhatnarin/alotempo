# Carrier selection for Omnipulse (tenant #1)

Status: **owner chose Twilio as the initial single carrier on 2026-12-12 ([ADR-0032](../adr/0032-initial-carrier-twilio.md)); this wholesale plan is the option to revisit once the app is approved.** Prices are public list prices read on 2026-12-12 and engineering estimates; binding numbers come only from carrier quotes. Not legal advice: telemarketing scope per country needs counsel.

## Onboarding status (2026-12-12)
- Twilio (initial carrier, ADR-0032): account upgraded; buying numbers and creating SIP trunks wait for Twilio's compliance profile review (submitted, expected around 14 December).
- Telnyx (backup and long-term carrier): account created; Verified level, needed for international and AI calling, in progress, including a review of the AI voice use case.
- Grey-route ("less regulated") carriers are excluded: spam flagging, toll-fraud exposure and breach of caller-ID rules.

## Inputs
- Owner, 2026-12-12: about 30 agents, 6 to 8 hours a day; destinations mostly Spanish-speaking countries in South America and Europe, then GCC (no WhatsApp calling there, so PSTN), English-speaking countries and Türkiye.
- Derived: about 200,000 to 280,000 connected minutes a month ([sizing-assumptions.md](sizing-assumptions.md)).
- Architecture: our own media stack in Frankfurt (Kamailio, rtpengine, FreeSWITCH) with BYOC SIP and least-cost routing across several carriers (rulebook 05). Carriers connect over SIP/TLS + SRTP.

## What the rules mean for caller ID (the deciding factor)
| Region | Rule that matters | Consequence |
|---|---|---|
| Spain | Order TDF/149/2025: operators block calls from abroad that show a Spanish number; Spanish numbers need a local address. Law 10/2025 + CNMC resolution (in force 17 Oct 2026): in-scope companies must make commercial calls from the **400** range; customer service may use geographic, 800 or 900 numbers. | Calls must be handed into Spain over a Spanish-licensed route. If Omnipulse sells on behalf of in-scope Spanish companies, those campaigns need 400 numbers. |
| Mexico, Colombia, Argentina, Chile, Peru | Do-not-call registries (REPEP, No Llame), Colombia contact hours (Ley 2300), Chile 600/809 prefixes for mass calls. | Local numbers per country for answer rates and compliance; registry scrubbing per tenant campaign. |
| UAE | Inbound international calls show only allowlisted caller IDs, otherwise overstamped or rejected. Telemarketing to UAE consumers requires local numbers from UAE-licensed operators and approval (Cabinet Resolution 56/2024), 09:00 to 18:00, DNCR. | Calls to the UAE will show a foreign number. Marketing to UAE consumers is not possible from abroad without a UAE licence. |
| Saudi Arabia | Licensed termination only; foreign CLI frequently replaced. | Expect a foreign or overstamped caller ID; keep calls service-type. |
| UK, US | TPS / National DNC; valid callable caller ID on every call. | Local numbers from the carrier; registry scrubbing. |
| Türkiye | BTK anti-spoofing (calls from abroad cannot show +90 numbers), İYS consent for commercial calls, 2026 limits on fixed/0850 lines. International routes to Turkish mobiles are expensive. | A **Turkish-licensed operator** SIP trunk with Turkish numbers, so calls are domestic: correct caller ID and roughly a tenth of the international price. |

## Cost picture (estimate)
Assumed mix of minutes: Spain 20 %, Mexico 10 %, Colombia 10 %, Argentina 5 %, Chile 5 %, Peru 5 %, Saudi Arabia 8 %, UAE 7 %, UK 7 %, US 8 %, Türkiye 15 %; mostly mobile.

| Approach | Blended USD/min | At 240,000 min/month |
|---|---:|---:|
| Single retail CPaaS (Twilio list prices, Oct 2026) | ~0.13 | ~31,000 |
| Wholesale carriers + Turkish local trunk (estimate) | ~0.04 to 0.06 | ~10,000 to 14,000 |

GCC, Türkiye-via-international and Argentine mobiles make up about 80 % of the retail cost. Moving Türkiye to a domestic trunk and buying wholesale elsewhere is where the money is. WhatsApp calling where it is accepted (outside the GCC) can move further minutes off PSTN.

## Recommendation
1. **Primary carrier: Telnyx.** Owns its network and holds local licences in many of the target countries, has EU points of presence, SIP/TLS + SRTP, numbers in Spain, Mexico, Colombia, Chile, Peru, Argentina, UK and US, and an API to provision numbers per tenant (fits multi-tenant BYOC and white-label).
2. **Second carrier for least-cost routing and failover: DIDWW** (EU-based wholesale carrier, A-Z termination, LatAm and EU numbers). Every destination has two routes; quality scoring picks per call (rulebook 05).
3. **Türkiye: a Turkish-licensed operator** (candidates Verimor, Netgsm) for Turkish numbers and domestic termination.
4. **GCC: international termination** through the two carriers above; caller ID will be foreign. Marketing to UAE consumers stays out of scope unless Omnipulse gets a UAE licence.
5. **Spain:** Spanish geographic numbers for service calls; 400 numbers for in-scope commercial campaigns, provisioned through the Spanish-licensed carrier.

Next steps after the owner's go: request quotes and KYC requirements from the three carriers, then an ADR recording the final choice and per-country routing.

## Open questions for Omnipulse
- Are the calls sales (commercial) or customer service/collections, per country? This decides Spain 400 numbers and UAE feasibility.
- Does Omnipulse (or its clients) have a legal entity or address in Spain, the UAE or any LatAm country? Local numbers often require one.
- Peak simultaneous calls (assumed 45).

## Sources
- [Spain 400 numbers (Global Call Forwarding)](https://www.globalcallforwarding.com/blog/spain-400-numbers-outbound-calls/), [Order TDF/149/2025 summary (Sinologic)](https://www.sinologic.net/en/2025-03/5-changes-every-operator-must-know-order-tdf-149-2025.html), [Spain 400 prefix (The Leader)](https://theleader.info/2026/08/12/spain-strikes-back-against-scam-calls-with-new-400-prefix/), [Germany/Spain carrier rules (Dograh)](https://www.dograh.com/hub/blogs/outbound-calling-api-germany-spain)
- [UAE caller ID allowlisting (DIDLogic)](https://didlogic.com/learn/uae-caller-id-allowlisting/), [Calling rules by country (DialerSeat)](https://dialerseat.com/data/calling-rules-by-country)
- [BTK CLI rules](https://www.btk.gov.tr/uploads/pages/slug/cli-usulesaslar-5a5e158d03608.pdf), [BTK 2026 spam measures (Karar)](https://www.karar.com/teknoloji-haberleri/internetsiz-ev-kalmasin-aramalarina-son-btkdan-spam-sms-ve-yurt-2040312), [İYS](https://iys.org.tr/iys/sss)
- Twilio Elastic SIP list prices: [Spain](https://www.twilio.com/en-us/sip-trunking/pricing/es), [Mexico](https://www.twilio.com/en-us/sip-trunking/pricing/mx), [Colombia](https://www.twilio.com/en-us/sip-trunking/pricing/co), [Argentina](https://www.twilio.com/en-us/sip-trunking/pricing/ar), [Saudi Arabia](https://www.twilio.com/en-us/sip-trunking/pricing/sa), [UAE](https://www.twilio.com/en-us/sip-trunking/pricing/ae), [Türkiye](https://www.twilio.com/en-us/sip-trunking/pricing/tr); [Telnyx SIP pricing](https://telnyx.com/pricing/elastic-sip); [DIDWW termination](https://didww.com/services/two-way-sip-trunking/outbound-sip-trunking/international-voip-termination)
