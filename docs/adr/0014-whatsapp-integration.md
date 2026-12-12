---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0014: WhatsApp integration

## Context and problem statement

Tenants need a shared WhatsApp inbox and WhatsApp calling at the lowest cost, owning their numbers.

## Considered options

1. Through a Business Solution Provider (BSP)
2. Direct Cloud API with SellTickets as Meta Tech Provider and Embedded Signup

## Decision outcome

Chosen option: option 2. Messaging webhooks verified with `X-Hub-Signature-256`; calling over SIP into Kamailio so WhatsApp calls are ordinary call legs.

### Consequences

- Good: no BSP mark-up, tenant owns its WABA.
- Bad: Meta business verification and Tech Provider onboarding are on the critical path for Milestone 2.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
