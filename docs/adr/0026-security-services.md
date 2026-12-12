---
status: accepted
date: 2026-12-12
deciders: Claude (engineering authority delegated by the owner, Serhat Narin, 2026-12-12)
---

# ADR-0026: Organization security services administered from the security account

## Context and problem statement

Rulebook 03 requires threat detection, a tamper-evident audit trail, configuration compliance checks and ISO 27001 / SOC 2 readiness. The alotempo accounts (ADR-0002) sit in an AWS Organization whose management account also runs other SellTickets workloads, which must not be changed.

## Considered options
1. Run each service from the management account.
2. Delegate every security service to the alotempo `security` account and keep audit evidence in the `log-archive` account (AWS Security Reference Architecture).

## Decision outcome

Option 2, in stack `infra/terraform/security-services`:
- **Delegation.** The management CI role only enables trusted access and names `security` as delegated administrator for GuardDuty, Security Hub, CloudTrail, AWS Config and IAM Access Analyzer. Its deploy role gets read-only access to the organization's structure.
- **GuardDuty.** Administrator detector in `security`; `log-archive`, `staging` and `production` added as members explicitly, so the management account is untouched. New accounts joining later are enabled automatically. Protection plans: S3, EBS malware, RDS login, Lambda network, Runtime Monitoring with managed agents for ECS Fargate and EC2.
- **Security Hub.** Central configuration; one policy (AWS Foundational Security Best Practices and CIS AWS Foundations Benchmark v3.0.0, every control on) associated with the `alotempo` OU only.
- **AWS Config.** Recorder in every alotempo account (service-linked role, all resource types, continuous), delivering to one KMS-encrypted bucket in `log-archive`; 2-year history retention.
- **CloudTrail.** One organization trail (all accounts, all regions, management events, log-file validation), owned and managed by the management account (the Terraform AWS provider cannot read back a trail created by the delegated administrator, issue #51505). The management CI role may manage only `alotempo-*` trails and is denied DeleteTrail and StopLogging; any IAM role it creates carries `alotempo-management-boundary`. `security` remains CloudTrail delegated administrator for viewing. Logs go to a KMS-encrypted bucket in `log-archive` with S3 Object Lock in compliance mode for 730 days, a copy in CloudWatch Logs (365 days, management account, as CloudTrail requires) for alarms and queries, and an SNS topic for delivery notices. The trail also records the management account, which gives SellTickets an audit trail of the CI role's own actions.
- **IAM Access Analyzer.** Organization analyzer in `security` reporting anything shared outside the organization.
- **Regions.** Member accounts may use only `eu-central-1` (organization SCP). A region is added only together with its security services; `eu-west-1` returns with disaster recovery.
- **Inspector** (ECR and EC2 vulnerability scanning) is added with the media servers, the first EC2 workload.

### Consequences
- Good: one place to see and act on findings; evidence that no account, including the root user, can alter; no change to other SellTickets workloads beyond being recorded by the trail.
- Bad: about 60 USD/month (docs/architecture/cost-estimate.md); trail logs cannot be deleted before 730 days, by design.
- Two static-analysis findings that AWS makes unavoidable (SSE-S3 on the S3 access-log bucket; no cross-region copy of audit logs until a second region is allowed) are suppressed only through the owner-approved register `docs/security/scanner-exceptions.md` (EXC-003 to EXC-006), reviewed by 2027-06-12.
