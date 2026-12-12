# Voice quality and channels · Ses kalitesi ve kanallar

### HD voice with Opus, tuned for real-world networks
TR: Gerçek ağ koşullarına göre ayarlanmış Opus ile HD ses
- Status: decided
- Why it matters: wideband Opus with forward error correction and adaptive jitter buffering keeps calls clear on home broadband and mobile hotspots.
- Evidence: rulebook 05, ADR-0006
- Since: 2026-12-12

### Quality targets: MOS 4.0+, under 150 ms, connected in under 2 s
TR: Kalite hedefleri: MOS 4.0+, 150 ms altı gecikme, 2 saniyede bağlantı
- Status: target (publish only with measured results)
- Why it matters: concrete, measurable promises instead of "crystal clear"; per-call telemetry will provide the numbers.
- Evidence: rulebook 05
- Since: 2026-12-12

### Bring your own carrier, or use ours with least-cost routing
TR: Kendi operatörünüzü getirin ya da en düşük maliyetli yönlendirmeyle bizimkini kullanın
- Status: decided
- Why it matters: no lock-in to a per-minute CPaaS. Tenants keep their SIP trunks or use wholesale routes scored on quality, with automatic failover between carriers.
- Evidence: rulebook 05, ADR-0006
- Since: 2026-12-12

### Releases never drop a call
TR: Güncellemeler görüşmeyi asla düşürmez
- Status: target
- Why it matters: media servers drain gracefully, so updates happen during business hours without cutting customers off.
- Evidence: rulebook 05, ADR-0006
- Since: 2026-12-12

### Voice and WhatsApp in one place, including WhatsApp calling
TR: Ses ve WhatsApp tek yerde, WhatsApp aramaları dahil
- Status: decided
- Why it matters: WhatsApp messages and calls arrive in the same queues as phone calls, with opt-in and 24-hour window rules enforced automatically.
- Evidence: ADR-0014
- Since: 2026-12-12

### Pay per second, see every cent
TR: Saniye bazında ödeme, her kuruşu görün
- Status: decided
- Why it matters: per-second rating from call records into a double-entry prepaid wallet, reconciled daily against carrier invoices; spend caps prevent surprises.
- Evidence: ADR-0012
- Since: 2026-12-12
