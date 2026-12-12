---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0006: Media and SIP stack

## Context and problem statement

Cost-first, self-hosted voice with listen/whisper/barge, WebRTC with Opus, and high media capacity.

## Considered options

1. Asterisk (ARI) behind Kamailio
2. FreeSWITCH behind Kamailio and rtpengine
3. Commercial CPaaS (per-minute SDKs)

## Decision outcome

Chosen option: option 2. Kamailio at the edge (TLS, WSS, auth, anti-fraud, dispatcher, carrier routing), rtpengine for media anchoring (DTLS-SRTP/ICE towards browsers and WhatsApp), FreeSWITCH pool on private subnets. Asterisk/ARI remains the documented fallback.

### Consequences

- Good: built-in eavesdrop, strong per-node media capacity, native WebRTC/Opus.
- Bad: specialised skills; mitigated by SIPp and browser test suites and an on-call VoIP specialist.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
