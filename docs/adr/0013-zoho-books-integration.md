---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0013: Zoho Books integration

## Context and problem statement

SellTickets Ltd invoices tenants from Zoho Books (organisation in Ras Al Khaimah, base currency AED).

## Considered options

1. Manual invoicing from exported reports
2. One-way, idempotent push of contacts, invoices and payments with nightly reconciliation
3. Two-way sync

## Decision outcome

Chosen option: option 2. Platform ledger is the usage system of record; Zoho Books is the accounting system of record. OAuth credentials in Secrets Manager.

### Consequences

- Good: no double entry by hand, reconcilable.
- Bad: edits made directly in Zoho Books are not pulled back; process rule: correct in the platform, re-push.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
