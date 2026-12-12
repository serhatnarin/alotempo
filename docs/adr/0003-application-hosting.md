---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0003: Application hosting

## Context and problem statement

The rulebook requires one immutable artefact promoted from staging to production, zero-downtime deploys, tested rollback and all infrastructure as code. Laravel Forge provisions servers and deploys by running build scripts on each server.

## Considered options

1. Laravel Forge on EC2
2. Laravel Cloud
3. Containers on AWS ECS Fargate, defined in Terraform/OpenTofu
4. Kubernetes (EKS)

## Decision outcome

Chosen option: option 3. Web, Reverb, Horizon workers and scheduler run as separate ECS Fargate services from one signed image promoted by digest. Voice components run on EC2 (see ADR-0006). EKS is rejected as unnecessary operational weight at this scale.

### Consequences

- Good: immutable artefacts, autoscaling, no servers to patch in the PHP tier, full reproducibility.
- Bad: more Milestone 0 setup than Forge.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
