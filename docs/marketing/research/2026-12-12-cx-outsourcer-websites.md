# Content inspiration: the largest CX outsourcers' websites

Reviewed 2026-12-12 under [ADR-0028](../../adr/0028-marketing-notes-habit.md). These notes cover page structure, themes and kinds of proof only. No competitor text, imagery or layout may be copied onto alotempo.com.

## Who is largest (verified 2026-12-12)

| # | Company | Latest reported revenue | Notes |
| --- | --- | --- | --- |
| 1 | TP (Teleperformance) | EUR 10.21 bn (FY2025) | Listed in Paris; teams in close to 100 countries. |
| 2 | Concentrix | USD 9.83 bn (FY ended Nov 2025) | Listed in the US; absorbed Webhelp in 2023. |
| 3 | Foundever | about USD 4 bn (2023, last public figure) | Private (Sitel and Sykes merged); about 130,000 associates; financial restructuring reported in 2026. |
| 4 | TELUS Digital | not reported separately since 2025 | TELUS bought out the minority shareholders, closing 31 Oct 2025; it was a listed company until then. |
| 5 | TTEC | USD 2.14 bn (FY2025) | Listed in the US; revenue fell 3.2% in 2025. |
| 6 | Alorica | not disclosed | Private, US-based. |
| + | TaskUs | USD 1.18 bn (FY2025, up 19%) | The fastest grower of the group; included as a digital-native reference. |

Sources: TP 2025 annual results press release; Concentrix FY2025 results (SEC 8-K); TTEC FY2025 results; TaskUs FY2025 results; Wikipedia for Foundever and TELUS; en-contact.com (April 2026) on Foundever.

## Site by site (homepages, December 2026)

| Site | Hero idea | Structure | Proof used | Main CTA |
| --- | --- | --- | --- | --- |
| tp.com | People, process and AI working together | Value pillars, industries, service cards, AI product line, analyst quote, two case studies, contact form | Share of famous-brand clients, years in business, 400+ languages, average client tenure | "Talk to an expert" |
| concentrix.com | Turning ambition into operations | News, sponsorship story, stats band, AI thought leadership, six capabilities, AI self-assessment, industries, partner logos, AI products, case studies, insights | Fortune 500 count, clients running AI in production, patents, ISO 42001, analyst "leader" badges | "Let's go" / contact |
| foundever.com | Reinventing how CX is done | Culture first, stats at a glance, results video, three ways we help, awards, **FAQ (including data security)**, insights | eNPS, languages, headcount, countries, brands served; HIPAA, PCI DSS, GDPR, SOC 2, TISAX | "Let's talk" (repeated) |
| telusdigital.com | The CX transformation partner | Client logo wall, five-stage customer journey, four solution pillars, testimonials, five differentiators, case-study carousel with one metric each | 600+ clients, engagement score, case metrics | "Talk to our experts" |
| ttec.com | Digital CX technology and services | Partner logos, who we are, outcome metrics linked to cases, three customer pain points, scale stats, industries, **named executives answer FAQs** | Years, continents, languages, partners, patents, clients, employees | "Book a meeting" |
| alorica.com | Performance starts with culture | Three partnership pillars, "results" metrics band, one testimonial, news, closing CTA | Agent ramp speed, self-service shift, NPS gain, workplace awards | "Let's talk" |
| taskus.com | Agentic AI that works | Mission, three value pillars, locations map, partners and certifications strip, executive testimonials, analyst report | Countries, languages, PCI DSS, HIPAA, HITRUST, ISO, NIST | "Speak with an expert" |

## Patterns that repeat across all of them

1. **One-line positioning hero** that pairs people with AI. Every site now says "human + AI".
2. **A stats band** of four to eight numbers, usually scale (headcount, countries, languages, years).
3. **Outcome-framed services**, not feature lists (Concentrix groups services by business outcome).
4. **Industry tiles** (8 to 12 verticals) leading to vertical pages.
5. **Case studies with one headline metric each** (conversion, first-contact resolution, CSAT, NPS).
6. **Third-party validation**: analyst matrices (Everest, NelsonHall, Gartner, ISG), workplace awards, certification badges.
7. **People and culture** as proof of quality (eNPS, Great Place to Work).
8. **A single, repeated conversational CTA** ("Let's talk", "Talk to an expert").
9. **Trust footer**: ethics hotline, accessibility statement, modern-slavery and supplier codes.
10. Tone: confident and short, but heavy on jargon ("agentic", "orchestrate", "end-to-end"), and many claims cannot be checked.

## Where alotempo can be different

These outsourcers sell *people* to brands. alotempo sells a *platform* to call centres, including outsourcers. Our proof is product truth, not headcount.

- **Nobody leads with agent dignity.** None of the seven homepages says what it will not do to agents. "We never record your agents' screens, webcams or keystrokes" is a clean, ownable message for remote work.
- **Nobody publishes measured quality.** No homepage shows uptime history or audio quality. A live status page and published MOS, latency and setup-time distributions (once measured) would stand out.
- **Security appears as badge walls.** We can explain each control in one plain sentence (EU-only hosting, no public servers, two-year tamper-proof audit trail) and back it with a public trust centre and sub-processor list.
- **Turkish is an afterthought.** The global homepages are English-first with a handful of language switches (Foundever five European languages, TELUS Digital five, TaskUs four); Turkish appears, if at all, on separate country pages. A complete Turkish product site from day one is a home-market advantage.
- **No price transparency** (they sell services). Clear per-agent and per-second pricing would be a differentiator; the commercial model is still an owner decision.
- **Jargon fatigue.** An Apple-like voice (short, concrete sentences, one idea per screen) contrasts sharply with "orchestrating agentic transformation".

## Sections worth adapting (in our own words and design)

| Their pattern | alotempo version |
| --- | --- |
| Stats band of scale numbers | Product truths: "EU only", "0 public servers", "2-year audit trail", later measured MOS and uptime. Only `live` notes. |
| FAQ on data security (Foundever) | A short trust FAQ on the home page linking to a full trust centre. |
| Executives answer questions (TTEC) | Engineering notes: short, signed explainers on how a strength works (from our ADRs). |
| Customer-journey framing (TELUS Digital) | The agent's day: sign in with a passkey, network check, first call, WhatsApp, wrap-up, all from home. |
| Outcome-grouped services (Concentrix) | Group features by call-centre outcome: hire anywhere, sound great, stay compliant, control cost, keep your brand. |
| Case study with one metric | Later, with tenant permission: Omnipulse as launch customer (agent onboarding time, quality, cost per minute). |
| Certification badges | Only real certifications once obtained; until then "designed for ISO 27001 and SOC 2" in text, never as badges. |
| Repeated single CTA | One CTA everywhere: book a demo (TR: demo planlayın). |
| Trust footer | Security.txt, responsible disclosure, sub-processors, DPA, accessibility statement, status page. |

## Suggested site map (draft)

1. **Home**: one promise (remote agents, office-grade calls), then one screen each for anywhere, sound, data stays yours, security, brand, and a demo CTA.
2. **Product**: agent desktop, voice and carriers, WhatsApp, supervisor and quality, AI (opt-in), mobile.
3. **Trust**: security, privacy (GDPR and KVKK), EU residency, sub-processors, status, audit and retention.
4. **For outsourcers** and **for in-house teams**: same product, two framings (white label and multi-client versus brand control).
5. **Pricing** (when decided).
6. **Company**: SellTickets, principles (agent dignity), contact.

## Apple-like direction (spirit, not copy)

Large type, one idea per scroll section, product UI and calm generated imagery, short sentences, generous space, few colours, motion only where it explains something. Original layouts and words. Imagery is generated later with ElevenLabs following [imagery/README.md](../imagery/README.md).

## Avoid

Copying any competitor tagline or phrase; client-logo walls before we have permission; unverifiable superlatives ("crystal clear", "world-class"); certification badges we do not hold; anything implying agent monitoring.
