---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0010: Real-time updates

## Context and problem statement

Wallboards, agent state and inbox updates need WebSockets.

## Considered options

1. Laravel Reverb on ECS
2. Managed service (Pusher, Ably)
3. API Gateway WebSockets

## Decision outcome

Chosen option: option 1, Reverb on its own ECS service with Redis for horizontal scaling, behind the ALB and Cloudflare.

### Consequences

- Good: data stays in our AWS region; no per-message vendor cost.
- Bad: we operate it; covered by autoscaling and alerts.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
