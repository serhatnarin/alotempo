# Security and trust · Güvenlik ve güven

### No public servers: the app is reachable only through an encrypted outbound tunnel
TR: Açık sunucu yok: uygulamaya yalnızca şifreli, dışa açılan bir tünel üzerinden erişilir
- Status: decided (edge and tunnel infrastructure live in staging and production; the application is not deployed yet)
- Why it matters: there is no inbound port, load balancer or public IP on the application to attack; web traffic passes a global edge with WAF, DDoS protection and rate limiting first.
- Evidence: ADR-0025
- Since: 2026-12-12

### Tamper-proof audit trail kept for two years
TR: İki yıl saklanan, değiştirilemez denetim kaydı
- Status: live (cloud activity trail); built, not yet deployed (in-app tenant audit log)
- Why it matters: every administrative action on the platform's cloud is recorded in write-once storage that nobody, including us, can alter or delete for 730 days. Each call centre also gets its own append-only audit log of sign-ins and security changes: the database itself refuses edits and deletions, and every entry is cryptographically chained to the one before, so any tampering is detectable.
- Evidence: ADR-0026, ADR-0037, rulebook 03, web/tests/Feature/Audit/AuditLogTest.php
- Since: 2026-12-12

### Continuous threat detection and security posture checks
TR: Sürekli tehdit tespiti ve güvenlik duruşu denetimi
- Status: live
- Why it matters: managed threat detection, malware scanning and runtime monitoring watch every environment; every account is continuously checked against the CIS benchmarks and the cloud platform's foundational security best practices, with findings in one place.
- Evidence: ADR-0026
- Since: 2026-12-12

### No passwords or access keys for infrastructure
TR: Altyapı için parola veya erişim anahtarı yok
- Status: live
- Why it matters: deployments use short-lived, keyless federation; staff use single sign-on with mandatory MFA and one-hour sessions; nobody holds standing administrator access.
- Evidence: ADR-0020, ADR-0021, ADR-0027
- Since: 2026-12-12

### Production changes need a named human approval
TR: Canlı ortamdaki her değişiklik isimli bir insan onayı gerektirir
- Status: decided
- Why it matters: code reaches production only as the exact build already tested in staging, and only after an MFA-protected approval. Automation can propose; it cannot approve.
- Evidence: ADR-0023, ADR-0024
- Since: 2026-12-12

### Multi-factor sign-in and passkeys for every user
TR: Her kullanıcı için çok faktörlü giriş ve geçiş anahtarı (passkey)
- Status: decided
- Why it matters: agent accounts are a prime phishing target; MFA is mandatory, passkeys preferred, and enterprise tenants can use their own SSO (SAML/OIDC).
- Evidence: ADR-0018, rulebook 03
- Since: 2026-12-12

### Your data is walled off at the database, not just in code
TR: Verileriniz yalnızca kodda değil, veritabanı seviyesinde ayrılır
- Status: decided (database isolation built and proven by automated tests on every change; becomes live when the application is deployed; per-tenant keys still to build)
- Why it matters: PostgreSQL row-level security is forced for every tenant table and per-tenant encryption keys protect files and secrets, so one call centre can never see another's data even if application code has a bug. Automated tests deliberately skip the application's own filters and prove the database still refuses to show or accept another call centre's rows.
- Evidence: ADR-0005, ADR-0034, web/tests/Feature/Tenancy, rulebook 02
- Since: 2026-12-12

### Built to enterprise security standards from day one
TR: İlk günden kurumsal güvenlik standartlarına göre inşa edildi
- Status: target (no certification claimed)
- Why it matters: designed to OWASP ASVS Level 2 with ISO/IEC 27001 and SOC 2 readiness, fixed vulnerability remediation deadlines (Critical 48 h, High 7 days) and a penetration test before general availability. Publish only "designed for"; never "certified" until an audit is passed.
- Evidence: rulebook 03
- Since: 2026-12-12

### Toll-fraud and spend protection built in
TR: Dahili ücret dolandırıcılığı ve harcama koruması
- Status: decided
- Why it matters: per-tenant spend caps, destination allow-lists and anti-fraud at the SIP edge stop a compromised account from running up a carrier bill overnight.
- Evidence: ADR-0006, ADR-0012, rulebook 03
- Since: 2026-12-12

### Call notes are encrypted before they reach the database
TR: Çağrı notları veritabanına ulaşmadan önce şifrelenir
- Status: decided (built 2026-12-13, not yet deployed)
- Why it matters: what agents write after a call often holds personal details; notes are encrypted by the application, never written to logs or audit trails, readable only by the agent who wrote them, supervisors and quality reviewers, and deleted together with the call record.
- Evidence: ADR-0044, web/tests/Feature/Telephony/CallNotesTest.php
- Since: 2026-12-13

### You see every action our staff take on your account
TR: Ekibimizin hesabınızda yaptığı her işlemi siz de görürsünüz
- Status: built, not yet deployed
- Why it matters: our own administration console has no passwords: staff sign in only through single sign-on with mandatory MFA, from an allow-list, with short sessions. The console shows directory facts only (name, address, status), never your users, calls or settings. Every action it takes on your call centre, such as creating it or inviting its first owner, is written to your own tamper-evident audit log as well as ours, so platform access is never invisible to you.
- Evidence: ADR-0048, web/tests/Feature/Platform/ConsoleTest.php
- Since: 2026-12-13
