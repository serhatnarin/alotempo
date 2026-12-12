---
status: proposed
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0008: TURN provider

## Context and problem statement

Agents work from anywhere, often behind restrictive firewalls; TURN on TLS 443 near the agent is required.

## Considered options

1. Self-hosted coturn in several AWS regions
2. Cloudflare TURN (anycast)
3. Both, offered as ICE servers

## Decision outcome

Chosen option: to be decided in Milestone 0 by a measured comparison (latency from Türkiye and the Gulf, cost per GB, availability). Default if no clear winner: option 3.

### Consequences

- Media through TURN is always SRTP-encrypted end to end, so either provider sees no call content.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
