# Agent experience and dignity · Temsilci deneyimi ve saygınlık

### Work from anywhere with office-grade calls
TR: Her yerden, ofis kalitesinde görüşme
- Status: decided
- Why it matters: the core promise. Agents need a browser and a headset; calls connect even behind strict hotel or corporate firewalls (TURN over TLS 443).
- Evidence: rulebook 05, ADR-0006, ADR-0008
- Since: 2026-12-12

### Zero install: the agent desktop runs in the browser
TR: Kurulum yok: temsilci masaüstü tarayıcıda çalışır
- Status: decided
- Why it matters: onboarding a remote agent takes minutes, with no IT visit and nothing to patch on personal devices; no tenant data is stored on the device beyond the browser session.
- Evidence: rulebook 05, rulebook 04, ADR-0009; agent desk page with browser calling built 2026-12-13 (not yet deployed)
- Since: 2026-12-12

### Callers never ring a headset nobody can hear
TR: Arayanlar, kimsenin duyamayacağı bir kulaklığa asla bağlanmaz
- Status: decided
- Why it matters: an agent can only be marked available while their browser phone is connected; if the connection drops or the agent closes the desk, they go offline automatically and calls go to the next agent instead of ringing out.
- Evidence: ADR-0042, agent desk tests (web/tests/Feature/Telephony/DeskTest.php)
- Since: 2026-12-13

### We never watch your agents
TR: Temsilcilerinizi asla izlemeyiz
- Status: decided (permanent product principle)
- Why it matters: no screen recording, webcam monitoring or keystroke logging, ever. Performance comes only from call and ticket events (handle time, wrap-up, schedule adherence). A strong differentiator for recruiting and retaining remote agents.
- Evidence: rulebook 00
- Since: 2026-12-12

### Pre-call network check and live call-quality feedback
TR: Görüşme öncesi ağ testi ve canlı ses kalitesi geri bildirimi
- Status: decided
- Why it matters: agents test bandwidth, jitter, loss and headset before a shift; supervisors see per-call quality and are alerted, so problems are fixed before customers notice.
- Evidence: rulebook 05
- Since: 2026-12-12

### Turkish and English from day one, keyboard-first, accessible
TR: İlk günden Türkçe ve İngilizce, klavye öncelikli, erişilebilir
- Status: decided
- Why it matters: agents live on hotkeys; the interface meets WCAG 2.2 AA and handles Turkish correctly (İ/ı), with more languages and right-to-left ready.
- Evidence: rulebook 10, ADR-0009
- Since: 2026-12-12

### Native mobile app that rings like a phone call
TR: Normal bir telefon araması gibi çalan yerel mobil uygulama
- Status: decided
- Why it matters: the iOS and Android app uses the operating system's own calling integration (CallKit, ConnectionService), so agents and supervisors receive calls reliably on mobile, which a web app cannot do on iOS.
- Evidence: ADR-0017
- Since: 2026-12-12
