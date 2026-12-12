---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0012: Billing ledger

## Context and problem statement

Seats, allowances, wholesale minutes and prepaid wallets must be exact and auditable.

## Considered options

1. Balance columns updated in place
2. Double-entry ledger with derived balances

## Decision outcome

Chosen option: option 2: integer minor units with ISO 4217, balanced entries, idempotency keys, reservations for in-progress calls, daily trial balance and carrier reconciliation.

### Consequences

- Good: provable correctness, audit trail.
- Bad: more complex reads; served by materialised balances rebuilt from entries.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
