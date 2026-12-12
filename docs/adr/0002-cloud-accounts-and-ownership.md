---
status: accepted
date: 2026-12-12
deciders: Serhat Narin (owner, SellTickets Ltd)
---

# ADR-0002: Cloud accounts and ownership

## Context and problem statement

SellTickets Ltd owns the product; Omnipulse Ltd is a tenant. The domain zone currently sits in the owner's Cloudflare account named "Omnipulse" and the repository under the personal GitHub account `serhatnarin`.

## Considered options

1. Keep everything in existing personal/Omnipulse accounts
2. Dedicated SellTickets AWS Organization (production, staging, security, log-archive accounts), SellTickets Cloudflare account and GitHub organisation

## Decision outcome

Owner decision 2026-12-12: use an AWS account the owner already has rather than signing up a new one.

Applied as: the existing account becomes (or already is) the management account of an AWS Organization. No alotempo workload runs in it; Terraform creates dedicated member accounts (security, log-archive, staging, production) under it, so isolation and the audit trail are kept. Cloudflare and GitHub follow option 2 before production traffic. The domain moves to the SellTickets Cloudflare account once Cloudflare allows a move (new registrations are locked for 60 days); the repository transfers to the SellTickets GitHub organisation (GitHub keeps redirects).

### Consequences

- Good: tenant and vendor separation, clean audit trail for ISO 27001/SOC 2, clear legal ownership.
- Bad: one-off migration effort for domain and repository.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
