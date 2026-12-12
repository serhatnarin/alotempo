# AI · Yapay zekâ

### AI that stays in the EU and never trains on your data
TR: AB'de kalan ve verilerinizle asla eğitilmeyen yapay zekâ
- Status: decided
- Why it matters: text AI runs through EU inference; the voice agent uses an EU-resident provider with zero retention; tenant data is never used to train models.
- Evidence: ADR-0015, rulebook 06
- Since: 2026-12-12

### Opt-in, disclosed and cost-capped
TR: İsteğe bağlı, açıkça bildirilen ve maliyeti sınırlı
- Status: decided
- Why it matters: AI is off until a call centre turns it on, callers are told when they speak with AI, and per-tenant cost caps prevent runaway bills.
- Evidence: rulebook 06
- Since: 2026-12-12

### Tested in Turkish and English before every change
TR: Her değişiklikten önce Türkçe ve İngilizce test edilir
- Status: decided
- Why it matters: prompts are versioned and evaluation suites in both languages gate every model or prompt change, so quality does not silently regress.
- Evidence: rulebook 06
- Since: 2026-12-12

### Answers grounded in your own knowledge base, kept private
TR: Size özel bilgi tabanına dayanan, gizli tutulan yanıtlar
- Status: decided
- Why it matters: retrieval indexes are isolated per tenant with the same database-level controls as all other data.
- Evidence: rulebook 06, ADR-0005
- Since: 2026-12-12

### Build your own AI agents, in your own words
TR: Kendi yapay zekâ temsilcilerinizi kendi kurallarınızla oluşturun
- Status: decided
- Why it matters: each call centre writes its own instructions, rules and opening lines per AI agent, tests them, and publishes versions it can roll back, without engineers.
- Evidence: ADR-0031
- Since: 2026-12-12

### Natural-sounding AI voice agents in Turkish and many more languages
TR: Türkçe ve daha birçok dilde doğal konuşan yapay zekâ temsilcileri
- Status: target
- Why it matters: callers get fast, natural conversations with interruptions handled, and are told up front that they are speaking with AI.
- Evidence: ADR-0031 (bake-off results to be added before publishing)
- Since: 2026-12-12

### Your knowledge base never leaves your private space
TR: Bilgi tabanınız size özel alanın dışına çıkmaz
- Status: decided
- Why it matters: documents a call centre uploads for its AI agents are stored and searched only inside its own isolated area in the EU, are not handed to the voice vendor, and are deleted with the account.
- Evidence: ADR-0031, ADR-0005
- Since: 2026-12-12

### AI and human agents on one phone system
TR: Yapay zekâ ve insan temsilciler tek bir telefon sisteminde
- Status: decided
- Why it matters: AI calls use the same numbers, routing, recording rules, spend caps and fraud protection as human calls, and an AI agent can hand a caller to a person with a summary of the conversation.
- Evidence: ADR-0031, ADR-0006
- Since: 2026-12-12
