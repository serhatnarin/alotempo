---
status: accepted
date: 2026-12-12
deciders: Claude (engineering authority delegated by the owner, Serhat Narin, 2026-12-12)
---

# ADR-0020: CI access to AWS and the production approval gate

## Context and problem statement

Infrastructure is managed by Terraform run from GitHub Actions (ADR-0003). The AWS account already hosts other SellTickets workloads (EC2, PostgreSQL) that alotempo must never affect (ADR-0002). Long-lived AWS access keys are forbidden (03-security).

## Decision outcome

- GitHub Actions authenticates to AWS with OIDC (`token.actions.githubusercontent.com`); no access keys exist anywhere.
- Management account: one role, `alotempo-github-terraform-management`, trusted only for the OIDC subject `repo:serhatnarin@4801794/alotempo@1493516047:ref:refs/heads/main`. GitHub issues subjects with immutable owner and repository IDs, so a deleted and re-created repository with the same name, or a renamed account, can never assume the role. Its permissions are attribute-based: it may create Organizations resources only with the tag `project=alotempo` and may change, move or attach only resources carrying that tag; it can never remove the tag, close accounts, or delete or leave the Organization. It may enable trusted access and delegated administration only for named security services in the home region, and assume `alotempo-bootstrap-admin` only in accounts of organization `o-1i50ahzuh6`. It has no workload permissions, so other projects in the management account are untouchable. IAM Identity Center permissions are added by a separate bootstrap change when human access is set up.
- Terraform creates each alotempo member account with the role name `alotempo-bootstrap-admin`, then creates least-privilege per-account plan and apply roles and stops using the bootstrap role for routine work.
- Terraform state: S3 bucket `alotempo-tfstate-135263545238-eu-central-1`, SSE-KMS with rotation, versioned, TLS 1.2+ only, S3 native lock files, server access logs to `alotempo-tfstate-logs-135263545238-eu-central-1` (2-year retention).
- Bootstrap is CloudFormation, deployed once by the owner (runbook `docs/runbooks/aws-bootstrap.md`).

### Production approval gate (open, owner choice before production exists)
GitHub "required reviewers" on environments is only available for private repositories on GitHub Enterprise Cloud. Until production exists, nothing customer-facing is deployed. Before the production account receives workloads, the owner chooses between:
1. GitHub Enterprise Cloud for the SellTickets organisation (required reviewers, audit log streaming), or
2. a manual-approval step outside GitHub (for example an AWS CodePipeline approval that only the owner's Identity Center user can grant).

### Consequences
- Good: no stored credentials; blast radius limited to alotempo; every change is traceable to a commit on `main`.
- Bad: if the repository moves to a SellTickets GitHub organisation, the owner ID in the trust condition changes and must be updated in the same change.
