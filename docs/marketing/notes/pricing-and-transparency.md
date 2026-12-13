# Pricing and transparency · Fiyat ve şeffaflık

### See your monthly cost before you talk to sales
TR: Satış ekibiyle konuşmadan önce aylık maliyetinizi görün
- Status: decided (calculator built; goes live with the public site)
- Why it matters: call centres build their own plan like ordering from a menu (agent teams, countries, AI voice agent campaigns, WhatsApp messages, recording), adding and removing items, and get an approximate monthly figure in seconds instead of waiting for a quote. Always shown with the note that it is an estimate and real charges may differ.
- Evidence: ADR-0033, `site/` cost calculator
- Since: 2026-12-12

### Prices by country, per minute, in plain sight
TR: Ülke ülke, dakika başına fiyatlar açıkça ortada
- Status: decided
- Why it matters: no hidden per-minute surprises; every destination's landline, mobile, number and WhatsApp price is listed, with the date the prices were checked.
- Evidence: ADR-0033, calculator price table
- Since: 2026-12-12

### Conservative estimates by design
TR: Bilerek temkinli hazırlanan tahminler
- Status: decided
- Why it matters: the estimate rounds every call up, assumes mostly mobile destinations and prices AI generously, so finance teams are less likely to be caught out. Never promise the bill will be lower; the published wording is that real charges may differ.
- Evidence: ADR-0033 ("safe side" assumptions), pricing engine tests
- Since: 2026-12-12

### AI calls charged only when answered
TR: Yapay zekâ aramaları yalnızca cevaplandığında ücretlendirilir
- Status: decided
- Why it matters: unanswered attempts cost nothing, so outbound AI campaigns are priced on real conversations.
- Evidence: ADR-0031, ADR-0033
- Since: 2026-12-12
