---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0011: Queues

## Context and problem statement

Idempotent jobs, retries, dead-letter handling and visibility.

## Considered options

1. Horizon on ElastiCache Redis
2. Amazon SQS

## Decision outcome

Chosen option: option 1, Horizon on Multi-AZ ElastiCache; jobs carry and re-validate `tenant_id`; outbox table for domain events.

### Consequences

- Good: Horizon dashboards and Laravel-native tooling.
- Bad: Redis durability is weaker than SQS; mitigated by the outbox and idempotent jobs.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
