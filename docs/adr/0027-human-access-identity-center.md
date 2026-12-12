---
status: accepted
date: 2026-12-12
deciders: Claude (delegated engineering authority), owner informed
---

# ADR-0027: Human access to AWS through IAM Identity Center

## Context and problem statement

People need to sign in to the alotempo AWS accounts to look at them, to diagnose non-production problems and, under ADR-0023, to approve production rollouts. The organization SCP forbids IAM users and access keys (ADR-0021), so humans need federated, short-lived, MFA-protected sessions. The owner enabled the organization instance of IAM Identity Center on 2026-12-12 (Frankfurt only, Identity Center directory as identity source, AWS-owned key).

## Considered options
1. Identity Center administered from the management account.
2. Identity Center administered from the security account as delegated administrator.
3. IAM roles assumed from management-account IAM users.

## Decision outcome

Option 2. AWS recommends delegating Identity Center administration to a member account so routine changes never run in the management account. Terraform (stack `infra/terraform/identity-center`) registers the security account as delegated administrator for `sso.amazonaws.com` and, through the security account's deploy role, manages groups, permission sets and account assignments. Option 3 is ruled out by the SCP and by long-lived credentials.

Access model (no one holds standing administrator access; every change still flows through Terraform from `main`):

| Group | Permission set | Accounts | Session |
| --- | --- | --- | --- |
| alotempo-operators | AlotempoOperator (PowerUserAccess: no IAM or Organizations) | security, log-archive, staging | 1 h |
| alotempo-read-only | AlotempoViewOnly (ViewOnlyAccess: configuration, not stored data) | all four | 4 h |
| alotempo-production-approvers | AlotempoProductionApprover (ViewOnlyAccess + approve `alotempo-production-*` pipelines) | production | 1 h |

- Users are created by the owner in the Identity Center console, because their names and e-mail addresses are personal data that must not live in Git. Terraform references users only by their opaque Identity Store user ID (`group_members`).
- MFA is required at every sign-in and users must register a device at first sign-in. AWS exposes these authentication settings only in the console, so the owner sets them (runbook `identity-center-owner-setup`); they are verified during each access review.
- AdministratorAccess is not granted (Checkov CKV_AWS_274 and least privilege).

### Consequences
- Good: no IAM users or keys; MFA and 1-hour sessions; every sign-in and action in CloudTrail; access defined in reviewed code.
- Good: the production approver can approve rollouts but cannot change production by hand, which keeps ADR-0023 meaningful.
- Bad: two settings (MFA policy, user creation) live outside Terraform and are checked by runbook rather than code.
- Open: an emergency (break-glass) path into production needs its own design. It requires management-account Identity Center changes, so it is delivered together with the production approval pipeline in a follow-up ADR; until then production changes go only through CI.
