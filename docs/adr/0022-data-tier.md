---
status: accepted
date: 2026-12-12
deciders: Claude (engineering authority delegated by the owner, Serhat Narin, 2026-12-12)
---

# ADR-0022: Data tier: Multi-AZ in every environment, IAM authentication for Valkey

## Context and problem statement

ADR-0004 chose RDS PostgreSQL 18 and ADR-0011 chose ElastiCache for queues and cache. The cost estimate planned staging with a single-AZ database and a single cache node. Staging must prove failover and zero-downtime deploys before production does (rulebook 09: deploys never drop calls), and the rulebook forbids suppressing security findings (Rule 0); Checkov flags single-AZ databases and caches. The cache also needs credentials that never sit in code, state or an unrotated secret.

## Decision outcome

- **Multi-AZ everywhere.** The `database` module always runs a synchronous standby; the `cache` module always runs at least two nodes with automatic failover. Staging and production differ only in instance size. Staging cost rises by about 80 USD/month (docs/architecture/cost-estimate.md).
- **PostgreSQL 18** (`engine_version = "18"`, automatic minor upgrades), one customer-managed KMS key per environment for storage, snapshots, Performance Insights, the RDS-managed master secret (rotated by RDS) and exported logs. TLS 1.2+ forced, SCRAM-SHA-256, IAM database authentication enabled, 35-day PITR, deletion protection and a final snapshot. Logs carry connections and errors but never statement text or bind values (rulebook 04).
- **Valkey 9.1** with encryption at rest (KMS) and TLS required, RBAC on a VALKEY user group (the built-in `default` user is off), and **IAM authentication** for the application user: workloads sign a short-lived token with their task role, so no cache password exists. The Laravel and Go clients implement the SigV4 token provider.
- Database and cache sit in the data subnets (no internet route) and admit only the workload security group, which arrives with the ECS services.

### Consequences
- Good: failover is exercised on staging before production; no long-lived cache secret; one key per environment's data for crypto-shredding.
- Bad: about 80 USD/month more for staging; application code must refresh the Valkey IAM token (valid 15 minutes, connections re-authenticate within 12 hours).
