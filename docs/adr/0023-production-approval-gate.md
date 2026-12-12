---
status: accepted
date: 2026-12-12
deciders: Serhat Narin (owner), recorded by Claude
supersedes: ADR-0020 section "Production approval gate"
---

# ADR-0023: Production approval gate in AWS

## Context and problem statement

ADR-0020 left the production approval gate open: GitHub "required reviewers" on environments needs GitHub Enterprise Cloud for private repositories (confirmed in GitHub's deployments-and-environments documentation, 2026-12-12). Production must not receive a workload change without the owner's explicit approval.

## Considered options
1. A manual approval step in AWS that only the owner's own AWS sign-in can grant.
2. GitHub Enterprise Cloud (about 21 USD per user per month) for required reviewers.
3. No approval step.

## Decision outcome

Chosen option 1, by the owner on 2026-12-12. GitHub Actions builds and promotes the same immutable artefact to staging; the production rollout runs in an AWS pipeline in the production path whose manual-approval action can be granted only by the owner's IAM Identity Center user (MFA). CI can start the pipeline but cannot approve it.

Infrastructure that holds no customer workload (network, empty data stores) continues to apply from `main`; any change that alters what serves customers in production passes through the approval.

### Consequences
- Good: no new subscription; approval tied to the owner's MFA-protected AWS identity and logged in CloudTrail.
- Bad: requires IAM Identity Center to be set up for the owner before the first production deploy; the approval lives in AWS rather than beside the commit in GitHub.
