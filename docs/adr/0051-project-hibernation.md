---
status: accepted
date: 2026-12-15
deciders: Serhat Narin (owner; put the project on hold 2026-12-14 and chose a complete stop 2026-12-15), Claude (engineering design under the delegation of 2026-12-12)
---

# ADR-0051: Stop the platform while the project is on hold

## Context and problem statement

On 2026-12-14 the owner put alotempo on hold for an unknown time (it may restart the next day, in two months, or never) and asked to stop the server charges without losing the work. The databases hold only dummy data and need not be kept (owner, 2026-12-14). On 2026-12-15 the owner asked to **stop completely and keep only a backup of the built files**.

What runs today (staging and production, `eu-central-1`): RDS PostgreSQL 18 Multi-AZ, ElastiCache Valkey, NAT gateways with Elastic IPs, ECS Fargate services (web, Cloudflare Tunnel connectors), KMS keys, logs, ECR images and the production release pipeline, plus the organisation-wide security baseline and the Terraform state in the management account. The media plane was built but never deployed. About 900 USD a month, almost all of it hourly-billed runtime.

Constraints:

- RDS can be stopped for only 7 days before it starts again; ElastiCache and NAT gateways cannot be stopped at all. A console "stop" is not a pause.
- Everything is Terraform applied by CI from `main`; production workloads change only through the approved release pipeline (ADR-0030). A hand-made change would drift from Git and fail or be undone on the next push (Rule 0).
- Data encrypted with a customer-managed KMS key is unreadable once the key is deleted; keys cost about 1 USD a month each, and nothing is charged for keys pending deletion.
- The CloudTrail log archive is under S3 Object Lock (compliance, 730 days) and cannot be deleted early.

## Considered options

1. **Decommission the environments through a lifecycle switch, keep the organisation and security baseline, archive the built files (chosen).**
2. **Hibernate**: remove only the hourly-billed runtime, keep the database as a snapshot plus keys, logs, images and pipeline. About 45 USD a month; restart in about an hour. Kept available in the same switch, but not what the owner chose.
3. **Destroy everything including accounts and the security baseline.** Saves a further ~5 USD a month, but closed accounts are unrecoverable after 90 days, a restart would rebuild the organisation, guardrails and access from scratch, and the remaining accounts' roles would be unwatched.
4. **Manual console stops.** Not possible for most items, drifts from Git.

## Decision outcome

Chosen option: **1.**

- `infra/lifecycle.json` gives each environment a state (`running`, `hibernating`, `hibernated` or `decommissioned`) and a `database_snapshot`. The environment stacks and the workloads stacks both read it; CI applies it like any change.
- `hibernating` removes the services (production through one approved release), lifts database deletion protection, names the final snapshot or, with `database_snapshot: null`, makes the database discard its data on delete (owner decision), and allows ECR repositories and the release buckets to be emptied. While any environment hibernates, CI job `archive-built-files` publishes a release `archive-<date>-<commit>` in the repository with every container image (`docker save`), the public website build, a full Git bundle and checksums.
- `decommissioned` makes CI run `terraform destroy` on the environment stack (the release buckets' `prevent_destroy` is removed in the same reviewed commit); the workloads stacks hold no resources, and image builds, smoke tests and release hand-over skip themselves.
- `hibernated` (alternative) removes the database after its named snapshot, the cache and the NAT gateways, and keeps everything else; the plan fails if tasks still run.
- **Kept**: AWS Organization and accounts, IAM Identity Center, account baselines, Terraform state, security baseline and log archive, Cloudflare zone and public website, domain, GitHub repository and the archive release.
- **Discarded** by owner decision: database contents, environment logs (an exception to ADR-0046's one-year retention, recorded here; they contained no personal data), the application key.
- Database deletion protection follows the lifecycle state: scanner exception EXC-010.

### Consequences

- Good: AWS cost falls from about 900 to about 6 USD a month; all work is in Git plus an archive release; stopping and restarting are reviewed commits, not console work.
- Good: hibernation stays available for a future pause where restart time matters.
- Bad: a restart from decommissioned rebuilds both environments: about half a day, a first-release database bootstrap (ADR-0049) and two production approvals; tenants and staff access are set up again.
- Bad: app.alotempo.com and staging.alotempo.com stop resolving; the public website stays.
- Neutral: GuardDuty, Security Hub, Config and the organisation trail keep watching the empty accounts for a few dollars a month.

## More information

- Runbook: [hibernation](../runbooks/hibernation.md).
- Related: ADR-0021, ADR-0022, ADR-0023, ADR-0025, ADR-0026, ADR-0030, ADR-0046, ADR-0049.
