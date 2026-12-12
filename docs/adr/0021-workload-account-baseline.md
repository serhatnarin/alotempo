---
status: accepted
date: 2026-12-12
deciders: Claude (engineering authority delegated by the owner, Serhat Narin, 2026-12-12)
---

# ADR-0021: Workload account baseline, deploy roles and permissions boundary

## Context and problem statement

The four alotempo member accounts (security 845037329623, log-archive 873971587067, staging 853395656330, production 927206674659) were created with an administrator role (`alotempo-bootstrap-admin`) reachable only from the management CI role. Routine deployments must not use an administrator role, and Terraform must be able to create roles for ECS tasks and EC2 media servers without being able to escalate its own privileges.

## Decision outcome

Stack `infra/terraform/account-baseline` (run from the management CI role through the bootstrap role) sets, in every member account:

- EBS encryption by default, S3 account-level public access block, IMDSv2 required by default.
- A GitHub OIDC provider and the role `alotempo-terraform-deploy`, trusted only for the immutable-ID subject of `main` (ADR-0020).
- The deploy role has AWS `PowerUserAccess` (no IAM, Organizations or account administration) plus a scoped IAM policy: it may create roles only under the `/alotempo/` path and only with the permissions boundary `alotempo-workload-boundary` attached; it may pass only `/alotempo/` roles.
- The boundary caps every workload role to the AWS services alotempo runs on (ECS, ECR, EC2, RDS, ElastiCache, S3, KMS, Secrets Manager, SSM, CloudWatch, SES, SNS, SQS, Bedrock and related), denies creating users, keys and identity providers, and denies changing the boundary, the deploy role or the bootstrap role.

Environment stacks (staging, production) run as `alotempo-terraform-deploy` in their own account; the bootstrap role is used only by the baseline stack.

### Consequences
- Good: no administrator credentials in routine deployments; no privilege escalation through IAM; identical, reviewable baseline in every account.
- Bad: adopting a new AWS service requires adding it to the boundary list in this stack first (a deliberate, reviewed change).
