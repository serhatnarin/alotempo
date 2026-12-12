# 05 · Telephony and Audio Quality

## Cost-first voice architecture
- Self-hosted, open-source media and signalling stack (selection by ADR, for example FreeSWITCH or Asterisk for media, Kamailio/OpenSIPS for SIP edge, coturn for TURN) instead of turnkey CPaaS voice SDKs priced per minute.
- **BYOC SIP:** tenants can bring their own carrier trunks; the platform also offers wholesale routes. Least-cost routing with per-destination rate tables, quality scoring (ASR, ACD, PDD, MOS) and automatic failover between carriers.
- Number inventory, porting and emergency-calling obligations handled per country; numbers are tenant-scoped.
- Rating and billing per second (or per tenant-contracted increment) from CDRs; every rated call reconciles against carrier invoices.
- Media servers scale horizontally, run in at least two AZs, and drain gracefully on deploy (no dropped calls during releases).

## Audio quality (target: Google Meet / Microsoft Teams level)
- WebRTC with Opus (wideband/fullband, FEC and DTX enabled), adaptive jitter buffer, browser-native AEC/NS/AGC, optional server-side noise suppression.
- ICE with STUN and TURN over UDP, TCP and TLS 443 so agents behind strict corporate/hotel firewalls still connect. TURN deployed in multiple regions close to agents; geo-routed.
- Pre-call network and device test for agents (bandwidth, jitter, loss, mic/headset check) with clear guidance.
- Per-call quality telemetry (RTT, jitter, packet loss, MOS estimate) collected via WebRTC stats, shown to supervisors and alerted on.
- Targets: estimated MOS ≥ 4.0 for 95% of calls; one-way mouth-to-ear latency ≤ 150 ms on normal connections; call setup ≤ 2 s.

## Agent desktop
- Browser-first (Chromium-based browsers, Firefox and Safari current versions) with zero-install. Optional thin desktop wrapper for Windows/macOS only via ADR, with signed builds and auto-update, minimal IT administration.
- Headset and device management in-app; reconnect automatically on network change without losing the call where technically possible.
- Never capture screen, webcam or keystrokes (see 00).

## Messaging channels
- WhatsApp Business Platform via Meta Cloud API with per-tenant credentials and templates; opt-in and 24-hour window rules enforced in code.
