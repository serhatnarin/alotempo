---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0005: Tenancy model

## Context and problem statement

Strict tenant isolation is non-negotiable; the platform is a data processor for many call centres.

## Considered options

1. Database per tenant
2. Schema per tenant
3. Shared schema with `tenant_id`, forced Row-Level Security and Laravel global scopes

## Decision outcome

Chosen option: option 3, with `SET LOCAL app.tenant_id` per transaction, app role without `BYPASSRLS`, per-tenant KMS keys for files and secrets, and a cell option (dedicated cluster, same code) for very large tenants.

### Consequences

- Good: one migration path, cheap tenants, isolation enforced by the database.
- Bad: every query path must set tenant context; enforced by an automated isolation test harness on every route and job.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
