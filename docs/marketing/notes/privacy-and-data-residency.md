# Privacy and EU data residency · Gizlilik ve AB'de veri saklama

### Your data stays in the EU (Frankfurt)
TR: Verileriniz AB'de (Frankfurt) kalır
- Status: live (infrastructure); guardrail enforced
- Why it matters: platform accounts are technically prevented from running anywhere except the EU (Frankfurt) region; adding a region requires a reviewed decision and its security services. Simplifies GDPR and KVKK cross-border questions.
- Evidence: ADR-0026 (region guardrail), rulebook 04
- Since: 2026-12-12

### GDPR and KVKK by design, with you in control as data controller
TR: Tasarımdan itibaren GDPR ve KVKK uyumu; veri sorumlusu olarak kontrol sizde
- Status: decided
- Why it matters: alotempo acts as processor, every tenant signs a DPA and a KVKK processing agreement, a public sub-processor list is kept, and data subject requests are handled with built-in tools within statutory deadlines.
- Evidence: rulebook 04
- Since: 2026-12-12

### Recording is off until you switch it on
TR: Kayıt, siz açana kadar kapalıdır
- Status: decided
- Why it matters: call recording needs a lawful basis chosen by the call centre, a configurable announcement per language and campaign, and captured consent or objection; playback and downloads are permissioned and audited.
- Evidence: rulebook 04
- Since: 2026-12-12

### Card numbers never reach our systems or recordings
TR: Kart numaraları sistemlerimize ve kayıtlara asla ulaşmaz
- Status: decided
- Why it matters: DTMF masking and hosted payment pages keep the call centre out of PCI DSS card-data scope.
- Evidence: rulebook 04
- Since: 2026-12-12

### Retention you configure, deletion you can prove
TR: Saklama süresini siz belirlersiniz, silmeyi kanıtlayabilirsiniz
- Status: decided
- Why it matters: every data category has a configurable retention period enforced automatically; when a tenant leaves, data is exported in open formats, then destroyed by deleting its encryption keys, with a deletion certificate.
- Evidence: rulebook 04, ADR-0005
- Since: 2026-12-12

### Phone numbers masked by role
TR: Telefon numaraları role göre maskelenir
- Status: decided
- Why it matters: agents see only what they need; no personal data, call content or transcripts in logs.
- Evidence: rulebook 04
- Since: 2026-12-12
