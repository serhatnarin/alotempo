---
status: accepted
date: 2026-12-12
deciders: Claude (delegated engineering authority), implements the owner's ADR-0023
---

# ADR-0030: Production release pipeline with owner approval

## Context and problem statement

ADR-0023 requires that any change altering what serves customers in production passes the owner's approval, granted through IAM Identity Center with MFA, and that CI can start but never approve a release. ADR-0024 promotes images by digest from staging to production. ADR-0027 created the `alotempo-production-approvers` group and its permission set. We need the mechanism that enforces this, before the first workload (the Cloudflare Tunnel connector, then the application) runs in production.

## Considered options
1. CodePipeline approval in front of an ECS deploy action that swaps image digests; Terraform owns the rest of the service definition.
2. CodePipeline that plans and applies a dedicated production *workloads* Terraform stack, with the owner approving the exact saved plan.
3. GitHub Actions environment approval (needs GitHub Enterprise; ruled out in ADR-0023).

## Decision outcome

Option 2. Option 1 gates only image changes and leaves two writers (Terraform and the pipeline) on the same task definitions, so configuration changes (environment, sizing, secrets wiring) could reach production without approval and the state would drift.

Design:
- **Split of stacks.** Network, data stores, registries and clusters (no customer-facing behaviour of their own) stay in the environment stacks applied from `main` (ADR-0020). Everything that serves customers (ECS task definitions and services, their scaling and alarms) lives in the workloads stack `infra/terraform/workloads`, applied directly in staging by CI and in production only by the release pipeline.
- **Release bundle.** After staging is applied and healthy, CI uploads an immutable bundle (the commit's `infra/terraform` tree, provider lock files and a manifest of image digests) to a versioned, KMS-encrypted release bucket in the production account. CI's production deploy role may only put objects there; it cannot start builds, approve or change the pipeline's resources outside Terraform.
- **Pipeline `alotempo-production-release`** (CodePipeline V2, production account), triggered by the bundle upload:
  1. Source: the bundle (S3, by version ID).
  2. Plan: CodeBuild runs `terraform plan` for the production workloads stack and stores the binary plan and a readable summary as artefacts.
  3. Approve: manual approval. The owner is notified by e-mail and opens the plan summary; only the `AlotempoProductionApprover` permission set may call `PutApprovalResult`. Approvals expire after 7 days (CodePipeline default) and are recorded in CloudTrail.
  4. Apply: CodeBuild applies exactly the approved saved plan, never a fresh one. ECS rolls out with the deployment circuit breaker and automatic rollback, so deploys never drop calls in progress on running tasks.
- **Runner.** CodeBuild uses a release-runner container image built by CI with a pinned Terraform version, stored by digest in ECR (same promotion path as application images), so no tool is downloaded at release time without verification.
- **State.** The production workloads stack keeps its state in a bucket in the production account, readable and writable only by the pipeline's CodeBuild role. The management-account CI role never touches it.
- **Permissions.** The CodeBuild role carries the workload permissions boundary (ADR-0021). The boundary gains `codebuild`, `codepipeline` and a narrowly scoped `iam:PassRole` (only `/alotempo/` roles, only to ECS tasks, CodeBuild and CodePipeline). Task and execution roles are created in the environment stacks, so the pipeline never creates IAM roles.

### Consequences
- Good: every production change to customer-facing services, including configuration, is visible as a plan and approved by the owner with MFA before it applies; CI cannot approve; the staging-tested digests are what production runs.
- Good: rollback is a new release of the previous bundle (same approval) or the ECS circuit breaker for failed rollouts.
- Bad: two applies per change (staging by CI, production by the pipeline) and about a minute of CodeBuild time per release; cost is a few US dollars a month.
- Bad: production workload changes wait for the owner. A second approver can be added to the group when the team grows.
