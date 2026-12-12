---
status: accepted
date: 2026-12-12
deciders: Serhat Narin (owner) approved the recommended option on 2026-12-12; Claude (engineering recommendation)
---

# ADR-0031: AI voice agents platform and tenant-authored agents

Refines [ADR-0015](0015-ai-provider-abstraction.md) (AI provider abstraction) for the voice-agent capability. Depends on [ADR-0005](0005-tenancy-model.md) (tenancy), [ADR-0006](0006-media-and-sip-stack.md) (media and SIP stack) and rulebooks [04](../rules/04-privacy-compliance.md) and [06](../rules/06-ai.md).

## Context and problem statement

Tenants want optional virtual AI agents that take inbound calls and place outbound calls, in several languages with Turkish first. Each tenant must be able to write its own instructions and rules ("trainings") per AI agent and upload its own knowledge base.

Constraints from the rulebook:

- EU processing and storage; no training on tenant data; zero retention at vendors where possible (04, 06).
- Per-tenant knowledge with PostgreSQL RLS and `pgvector`; retrieval can never cross tenants (02, 06).
- AI is opt-in per tenant and disclosed to callers. The EU AI Act transparency duty (Art. 50, applicable from 2026-08-02) also requires that people are told they are talking to an AI.
- Model and voice identifiers, prompts and rates are configuration, never code; prompts are versioned; Turkish and English evals gate every change; per-tenant cost caps (06).
- Carrier routing, number ownership, consent announcements, recording rules, spend caps and toll-fraud controls stay in our Kamailio + rtpengine + FreeSWITCH stack (05, ADR-0006).
- Voice targets: natural turn-taking, barge-in, and a response gap low enough that callers do not talk over the agent (target ≤ 1 s from end of caller speech to first agent audio at p95, measured per call).

## Considered options

Facts below were checked on 2026-12-12 against vendor documentation and recent independent price reviews (links under More information). Turkish quality must be confirmed by our own bake-off (see Decision outcome) before any contract is signed.

| # | Option | Turkish | EU processing | Telephony fit with our stack | Indicative cost per AI minute (USD, excl. carrier) | Tenant data control | Lock-in |
|---|---|---|---|---|---|---|---|
| 1 | **ElevenLabs Agents** (voice layer) with **our own "brain" as Custom LLM** (Bedrock EU + pgvector RAG) | Strong: Turkish in Flash v2.5, v3 Conversational, v4 Turbo TTS and Scribe STT | EU-isolated environment + Zero Retention Mode (Enterprise only) | Native SIP trunk: TLS 1.2+, SRTP, digest auth, EU static-IP endpoint, `X-` headers become variables, SIP transfers | ≈ 0.08 list (Enterprise negotiable) + LLM ≈ 0.01–0.03 | Prompts, rules, knowledge and tools stay in alotempo; vendor sees per-turn text and audio only | Low: voice layer is swappable because the brain is ours |
| 2 | ElevenLabs Agents with vendor-hosted LLM and vendor knowledge base | Strong | Same as 1, but some LLMs leave the EU or are unavailable under residency | Same as 1 | ≈ 0.08 + vendor LLM pass-through | Tenant documents and prompts stored at vendor; deletion and DSAR depend on vendor | High |
| 3 | OpenAI `gpt-realtime-2.1` / Azure OpenAI Realtime (speech-to-speech) | Good, not independently verified for call-centre Turkish | Azure: Sweden Central deployment with SIP; EU Data Zone for realtime not documented; OpenAI direct: EU residency for Realtime not documented | Azure SIP is inbound only per docs (refer for transfer); outbound needs a separate path | ≈ 0.06–0.11 (mini ≈ 0.02–0.05) with caching | Knowledge only through tool calls | Medium |
| 4 | Amazon Nova 2 / 2.5 Sonic (Bedrock) | **Not supported** (7 languages, no Turkish) | Stockholm only, not Frankfurt, no cross-region profile | Needs our own media bridge | ≈ 0.015 | Good (Bedrock) | Medium |
| 5 | Google Gemini Live (Vertex AI) | Reported regressions in newer live models' Turkish | EU availability limited to one native-audio model, with public reports of multi-turn failures in EU | Needs our own media bridge | Varies | Good | Medium |
| 6 | Vapi / Retell / similar orchestration platforms | Depends on chosen sub-vendors | Retell: US processing with SCCs; Vapi: EU region only on top support tier | SIP supported | Platform fee 0.05–0.07 **plus** every sub-vendor | Tenant config stored at a second intermediary | High, double margin |
| 7 | PolyAI and similar managed enterprise agents | Per engagement | Per contract | Per contract | Enterprise quotes | Vendor builds the agents, not the tenant | High; does not fit tenant self-service |
| 8 | Self-assembled pipeline on our infrastructure (LiveKit Agents or Pipecat on ECS, streaming STT + Bedrock + streaming TTS, each EU-endpoint) | Choose best-in-class per language (e.g. ElevenLabs or Deepgram STT, ElevenLabs TTS) | Fully EU, we pick each endpoint | Direct SIP from FreeSWITCH | ≈ 0.05–0.09 plus our compute and on-call | Full | Lowest; highest build and operating effort |

Options 4 and 5 fail hard requirements today (Turkish, Frankfurt/EU reliability). Options 6 and 7 add an intermediary that stores tenant configuration outside our control and conflicts with tenant self-service. Option 2 puts tenant knowledge bases and prompts into a vendor store, which weakens RLS-based isolation, crypto-shredding and DSAR handling.

## Decision outcome

**Recommended option: 1. ElevenLabs Agents (EU-isolated environment, Zero Retention Mode, Enterprise contract) as the real-time voice layer, with alotempo as the agent "brain" through the Custom LLM interface.**

**Fallback: 8. Self-assembled pipeline** on our own ECS in `eu-central-1` (LiveKit Agents or Pipecat, chosen by a later ADR), reusing the same brain endpoint unchanged. Azure OpenAI Realtime in Sweden Central (option 3) is kept on watch as a speech-to-speech alternative once EU Data Zone support for realtime is documented.

Why: ElevenLabs gives the best documented Turkish voice and recognition coverage with sub-200 ms TTS, an EU-isolated environment with zero retention, and a SIP trunk that fits FreeSWITCH (TLS, SRTP, digest auth, custom headers, warm and cold transfers). Keeping the brain in alotempo means tenant rules, prompts, knowledge, tool calls, guardrails and evals live under our RLS, audit and eval gates, and a vendor change only replaces the voice layer.

### How it fits together

```mermaid
flowchart LR
  PSTN[Carrier / BYOC SIP] --> KAM[Kamailio]
  KAM --> FS[FreeSWITCH]
  FS -- "SIP TLS + SRTP, X-Alotempo-Session" --> EL[ElevenLabs Agents EU<br/>STT · turn-taking · TTS]
  EL -- "initiation webhook (signed)" --> API[alotempo AI gateway<br/>eu-central-1]
  EL -- "Custom LLM, OpenAI-compatible, streamed" --> API
  API --> RAG[(PostgreSQL + pgvector<br/>RLS per tenant)]
  API --> BR[Bedrock EU inference]
  API --> TOOLS[Tenant tools: CRM lookup,<br/>callback, transfer to queue]
  EL -- "SIP transfer to queue" --> FS
```

- **Inbound:** the call reaches our stack first. FreeSWITCH plays the tenant's recording/consent announcement and the platform's mandatory AI disclosure, then bridges to the ElevenLabs SIP endpoint with an opaque, short-lived, signed `X-Alotempo-Session` header. No phone number, name or tenant identifier goes in headers.
- **Outbound:** our dialer places the call through our carriers (least-cost routing, spend caps, calling-hour and consent checks, including Türkiye's İYS commercial-communication consent for marketing calls, pending legal confirmation), then bridges the answered leg to ElevenLabs. ElevenLabs never dials the PSTN for us, so fraud controls and carrier costs stay ours.
- **Per call:** the initiation webhook (secret-authenticated) exchanges the session token for the published agent version's first message, language and voice. Every LLM turn goes to our Custom LLM endpoint, which resolves the tenant from the session, sets the RLS tenant context, retrieves from the tenant's index, applies guardrails, calls Bedrock in the EU and streams the reply.
- **Handoff to humans:** a `transfer_to_queue` tool returns a SIP transfer back to FreeSWITCH into a tenant ACD queue, with the AI's summary attached to the agent desktop.
- **After the call:** transcripts and summaries are stored in alotempo under the tenant's retention policy (04 defaults: 90 days). Vendor-side history is off (zero retention).

### Mapping tenant "trainings" and knowledge onto it

| Tenant concept | Where it lives | Notes |
|---|---|---|
| AI agent (persona, goals, languages, voice, opening line, business hours) | `ai_agents` and `ai_agent_versions` (tenant rows, RLS) | Draft → test → publish; published versions are immutable; rollback picks an earlier version. |
| Rules and instructions ("trainings") | Structured fields plus free-text instructions in the version | Compiled into the system prompt **under** a non-overridable platform policy layer (AI disclosure, no card data, no legal or medical advice beyond the knowledge base, escalate on request for a human). |
| Knowledge base | Tenant uploads to `tenants/{id}/` in S3 → malware scan → text extraction → chunks + embeddings (Bedrock EU) in `pgvector`, RLS-forced | Never uploaded to the vendor. Deletion, retention and off-boarding crypto-shredding work as for all tenant data. Retrieved text is treated as untrusted (prompt-injection defences). |
| Tools (CRM lookup, create ticket, book callback, transfer) | Platform-defined tools the tenant enables per agent; tenant CRM via the signed connector | Executed by alotempo, never by the vendor; every call audited. Card payments are never taken by the AI (DTMF hosted capture only). |
| Tests | Tenant-written test conversations per agent plus platform TR/EN golden sets | Must pass before publish (06). |
| Voice | Voice ID from the configured catalogue | Configuration data, never code. Voice cloning of real people needs written consent and is off by default. |
| Limits | Per-tenant minute allowance, concurrency and cost cap | Enforced before the call is bridged; usage posted to the billing ledger (ADR-0012). |

Vendor-side objects: one ElevenLabs agent "shell" per published alotempo agent version, created by our API with only voice, language and turn-taking settings, tagged with an opaque UUID. No tenant name, prompt text or document is stored at the vendor.

### Conditions before production (gates)

1. **Owner approval of the price.** The owner approved the vendor direction on 2026-12-12 and asked for an Enterprise quote; the contract is signed only after he approves the quoted terms: an Enterprise quote with EU isolated environment, Zero Retention Mode, DPA and sub-processor terms (Art. 28), no-training clause, and KVKK transfer terms.
2. **Two-week bake-off** on our SIP path in the languages tenant #1 calls in: Turkish, Spanish (Latin American and European), Arabic (Gulf) and English (owner, 2026-12-12): options 1 and 8 (and option 3 for reference) scored on Turkish word error rate on call-centre audio, naturalness (blind listening), response gap p50/p95, barge-in, number and address handling, and cost per minute. Option 1 proceeds if it meets the targets; otherwise option 8 is adopted by a superseding ADR.
3. Proof that the Custom LLM endpoint receives the session context on every turn for SIP calls, and that zero retention covers the chosen configuration (confirm with the vendor in writing).
4. DPIA for AI voice agents (04) and updated caller-facing notices; legal review of İYS and outbound AI calling in Türkiye.

### Pilot on the owner's existing plan (owner decision, 2026-12-12)

Before any Enterprise quote, the owner chose to run test calls on his existing ElevenLabs self-serve subscription so Omnipulse can judge quality and interest. That plan has no EU isolated environment and no Zero Retention Mode, so the pilot is an evaluation, never production:

- Synthetic data only: role-play by Omnipulse staff with invented customers; public or invented knowledge content. No real caller audio, customer records or CRM data.
- Testers are told the calls are processed by ElevenLabs outside the EU and kept only for the evaluation; audio recording off where possible, shortest available transcript retention, deletion when the pilot ends.
- Agents are built directly in the vendor workspace (vendor-hosted prompt and knowledge) because nothing touches alotempo or tenant data; no API keys enter alotempo code or config.
- Results (Turkish quality, response gap, interruptions, numbers and addresses, Omnipulse feedback) feed the bake-off and the Enterprise decision in gate 1.

### Consequences

- Good: best documented Turkish voice quality today with EU isolation; tenants get self-service agents while all tenant content stays under our RLS, audit, retention and evals; swapping the voice vendor does not touch tenant data or prompts.
- Good: one telephony path. AI calls use the same carriers, fraud controls, recording rules and billing as human calls.
- Bad: Enterprise contract and minimum commitment required for EU residency and zero retention; price to be negotiated.
- Bad: the Custom LLM path adds one network hop per turn (Frankfurt ↔ vendor EU region); mitigated by streaming and measured in the bake-off.
- Bad: vendor realtime speech-to-speech models cannot be used with a custom LLM; accepted, because control of tenant data outranks that feature.
- Neutral: ElevenLabs is already on the sub-processor list; no new sub-processor for option 1.

## More information

Owner summary and comparison: https://claude.ai/artifact/FLbx3tSX1fEBgMxnKwYMvZ

Sources checked 2026-12-12:

- ElevenLabs data residency: https://elevenlabs.io/docs/overview/administration/data-residency
- ElevenLabs Zero Retention Mode: https://elevenlabs.io/docs/eleven-api/resources/zero-retention-mode
- ElevenLabs SIP trunking: https://elevenlabs.io/docs/eleven-agents/phone-numbers/sip-trunking
- ElevenLabs Custom LLM: https://elevenlabs.io/docs/eleven-agents/customization/llm/custom-llm
- ElevenLabs personalization (initiation webhook): https://elevenlabs.io/docs/eleven-agents/customization/personalization
- ElevenLabs models and languages: https://elevenlabs.io/docs/overview/models
- ElevenLabs changelog 2026-11-30: https://elevenlabs.io/docs/changelog/2026/11/30
- ElevenLabs Agents pricing review (2026-11): https://www.stork.ai/blog/elevenlabs-agents-pricing-2026
- Bedrock regional availability (Nova Sonic): https://docs.aws.amazon.com/bedrock/latest/userguide/models-region-compatibility.html
- Nova 2 Sonic languages: https://rywalker.com/research/aws-nova-2-sonic
- OpenAI Realtime pricing (2026-11): https://www.forasoft.com/blog/article/openai-realtime-api-pricing
- Azure OpenAI Realtime SIP: https://learn.microsoft.com/en-us/azure/foundry/openai/how-to/realtime-audio-sip
- Gemini Live in EU (developer forum): https://discuss.ai.google.dev/t/vertex-ai-live-api-only-native-audio-reachable-in-eu-and-it-breaks-on-turn-2-cascade-models-return/144760
- European buyer's guide (Vapi, Retell residency): https://30elevate.com/en/blog/ai-voice-agent-platforms/
- Deepgram EU endpoint: https://deepgram.com/learn/deepgram-eu-endpoint-now-generally-available

Prices are list or third-party estimates in USD and change often; the billing ledger stores rates as configuration (ISO 4217 minor units), never in code.
