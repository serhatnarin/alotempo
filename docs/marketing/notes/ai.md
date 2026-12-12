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
