# White label and tenant control · Beyaz etiket ve kiracı kontrolü

### Your brand, your domain
TR: Sizin markanız, sizin alan adınız
- Status: decided
- Why it matters: call centres run alotempo under their own logo, colours, fonts and hostname (for example agents.yourcompany.com) with automatic certificates, and can send e-mail from their own verified domain.
- Evidence: ADR-0019
- Since: 2026-12-12

### Accessible by default, even with your colours
TR: Kendi renklerinizle bile varsayılan olarak erişilebilir
- Status: decided
- Why it matters: every brand palette is checked against WCAG 2.2 AA contrast; an inaccessible palette is rejected with a suggested accessible alternative.
- Evidence: ADR-0019
- Since: 2026-12-12

### Roles that match how call centres work
TR: Çağrı merkezlerinin çalışma şekline uygun roller
- Status: decided
- Why it matters: Owner, Admin, Supervisor, QA, Agent, Billing and Read-only roles, scoped to each call centre, with every permission change audited.
- Evidence: rulebook 03
- Since: 2026-12-12

### Platform staff access only with your visible, time-limited permission
TR: Platform personeli yalnızca sizin görebildiğiniz, süreli izinle erişir
- Status: decided
- Why it matters: support access to tenant data requires a grant the tenant can see, is time-boxed and audited.
- Evidence: rulebook 03
- Since: 2026-12-12

### Connects to your CRM
TR: CRM sisteminizle entegre
- Status: decided
- Why it matters: a versioned REST API (OpenAPI 3.1, idempotent writes, long deprecation windows) with HMAC-signed, replay-protected webhooks plugs into the CRM a call centre already uses.
- Evidence: rulebook 03, rulebook 07
- Since: 2026-12-12
