---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0004: Database engine and version

## Context and problem statement

Rulebook: PostgreSQL, newest major supported by Amazon RDS and pgvector. RDS supports PostgreSQL 18 since November 2025.

## Considered options

1. RDS PostgreSQL 17
2. RDS PostgreSQL 18
3. Aurora PostgreSQL

## Decision outcome

Chosen option: option 2: RDS PostgreSQL 18, Multi-AZ, encrypted with KMS, PITR, `pgvector`. Aurora is revisited by ADR if storage or read scaling demands it.

### Consequences

- Good: newest supported features and longest support window.
- Bad: some extensions may lag a new major; checked at provisioning.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
