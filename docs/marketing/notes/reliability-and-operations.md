# Reliability and operations · Güvenilirlik ve operasyon

### Every data store runs in two data centres at once
TR: Tüm veri katmanı aynı anda iki veri merkezinde çalışır
- Status: live (infrastructure)
- Why it matters: the database runs with a synchronous standby in a second availability zone and the cache fails over automatically, so losing a data centre does not lose calls or data.
- Evidence: ADR-0022
- Since: 2026-12-12

### Point-in-time recovery for 35 days
TR: 35 güne kadar herhangi bir ana geri dönüş
- Status: live (infrastructure)
- Why it matters: the database can be restored to any second in the last 35 days, encrypted with keys we manage per environment.
- Evidence: ADR-0022
- Since: 2026-12-12

### Availability and recovery objectives
TR: Erişilebilirlik ve kurtarma hedefleri
- Status: target
- Why it matters: 99.95% for the app, 99.99% for voice, RPO ≤ 5 min, RTO ≤ 1 h, with quarterly restore drills and a public status page. Publish only after measured history.
- Evidence: rulebook 09
- Since: 2026-12-12

### The exact build that was tested is the one that runs
TR: Test edilen sürümün aynısı çalışır
- Status: decided
- Why it matters: images are built once, scanned and promoted by digest from staging to production; nothing is rebuilt or hand-edited in production.
- Evidence: ADR-0024
- Since: 2026-12-12

### Everything as code, nothing configured by hand
TR: Her şey kod olarak; elle yapılandırma yok
- Status: live
- Why it matters: the whole cloud estate is defined in reviewed Terraform, so every change is traceable, reversible and repeatable.
- Evidence: ADR-0021, rulebook 00
- Since: 2026-12-12

### Breach notification in time for your 72-hour deadline
TR: 72 saatlik yasal süreniz için zamanında ihlal bildirimi
- Status: decided
- Why it matters: incident process is built so controllers can meet GDPR/KVKK notification duties.
- Evidence: rulebook 09
- Since: 2026-12-12
