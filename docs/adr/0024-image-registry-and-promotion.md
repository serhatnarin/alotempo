---
status: accepted
date: 2026-12-12
deciders: Claude (engineering authority delegated by the owner, Serhat Narin, 2026-12-12)
---

# ADR-0024: Container image registry and staging-to-production promotion

## Context and problem statement

Rulebook 09 requires the same immutable artefact to be promoted from staging to production. ECS Fargate (ADR-0003) needs a registry each environment can pull from without depending on the other environment's availability, and ADR-0023 requires production rollouts to pass the owner's approval.

## Considered options
1. One registry in staging, production pulls cross-account.
2. A separate shared-services account holding the registry.
3. Registries in both workload accounts; CI pushes to staging, ECR replicates every image to production.

## Decision outcome

Option 3. CI builds each image once and pushes it to `alotempo/<service>` in the staging account. ECR cross-account replication copies it, digest unchanged, to the identically configured repository in production. Production task definitions reference images by digest only, after the owner's approval (ADR-0023). Repositories are immutable-tag, KMS-encrypted with a per-environment key, scanned on push, with lifecycle rules (untagged images expire after 7 days; the latest 200 release tags are kept).

Option 1 couples production to the staging account. Option 2 adds an account (owner decision, ADR-0002) for no benefit at this size.

The ECS cluster in each environment runs on Fargate with Container Insights (enhanced) and ECS Exec encrypted with a per-environment key, every session logged for a year.

### Consequences
- Good: production can only run digests that were pushed to staging first; no cross-environment runtime dependency.
- Bad: two copies of every image (storage costs pennies at this scale); production repositories must exist before replication, which the stacks guarantee.
