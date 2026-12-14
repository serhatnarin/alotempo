---
status: accepted
date: 2026-12-14
deciders: Serhat Narin (owner; approved the pause 2026-12-14), Claude (engineering design under the delegation of 2026-12-12)
---

# ADR-0051: Hibernate the platform while the project is on hold

## Context and problem statement

On 2026-12-14 the owner put alotempo on hold for an unknown time: the project may restart the next day, in two months, or never. He wants the recurring infrastructure charges to stop, nothing that has been built to be lost, and a quick way to switch everything back on.

What runs today (staging and production, `eu-central-1`, see [cost-estimate](../architecture/cost-estimate.md) and [runbook](../runbooks/hibernation.md)): RDS PostgreSQL 18 Multi-AZ, ElastiCache Valkey (2 nodes), NAT gateways with Elastic IPs, ECS Fargate services (web and Cloudflare Tunnel connectors), plus the organisation-wide security baseline, release pipeline, KMS keys, Terraform state, ECR images and logs. The media plane (Kamailio, rtpengine, FreeSWITCH, call control) is built but was never deployed. About 95 % of the monthly bill comes from the database, cache, NAT and Fargate items, which bill by the hour whether or not anyone uses them.

Constraints that shape the answer:

- RDS can only be stopped for 7 days; it then starts again by itself and bills again. A stop is not a pause.
- Database snapshots, Terraform state, Secrets Manager values, SSM SecureString parameters (including the application key that decrypts encrypted columns) and logs are encrypted with our customer-managed KMS keys. Deleting a key makes everything it encrypted unreadable forever. Keys cost about 1 USD a month each.
- The S3 log archive uses Object Lock in compliance mode for 730 days; it cannot be deleted early by anyone.
- Everything is Terraform, applied by CI from `main`; production workloads change only through the approved release pipeline (ADR-0030). A hand-made console change would drift from Git and be undone or fail on the next push (Rule 0).

## Considered options

1. **Hibernate in code (chosen).** Add an explicit lifecycle state per environment (`running`, `hibernating`, `hibernated`) to the Terraform stacks. In `hibernated`, Terraform removes only the hourly-billed runtime (ECS services, RDS instance after a final snapshot, Valkey, NAT gateways and their Elastic IPs) and keeps everything that holds data, identity, keys or configuration. Restoring is a commit that sets `running` and names the snapshot; CI rebuilds the runtime from it.
2. **Scale down but keep running.** Single-AZ smallest RDS, one cache node, no NAT, services at zero. Instant restart, but still about 120 to 150 USD a month, and it changes the architecture (Multi-AZ) that the ADRs and tests assume.
3. **Tear everything down (`terraform destroy` of all stacks, close accounts).** Lowest cost (domain only), but KMS key deletion would destroy the snapshots and encrypted state, closed AWS accounts cannot be reused for 90 days and then are gone, Identity Center, the security baseline and the release path would have to be rebuilt and re-approved. A restart would take days, not an hour.
4. **Manual stop in the console.** RDS restarts after 7 days, ElastiCache and NAT gateways have no stop at all, and drift from Git breaks the next CI apply.

## Decision outcome

Chosen option: **option 1**, hibernation as a first-class, reviewed state of the infrastructure code, executed and reversed by CI.

- **Kept** (no or near-zero cost): AWS Organization and all accounts, IAM Identity Center and its users and groups, security baseline (CloudTrail, GuardDuty, Security Hub, Config, Access Analyzer), Terraform state bucket, every KMS key, Secrets Manager and SSM parameters, VPCs, subnets, route tables and security groups, ECS clusters and task definitions, ECR images, CloudWatch log groups (1-year retention, ADR-0046), the log archive, the release pipeline, SES identities, Cloudflare zone, tunnels, DNS and the public website, GitHub repository and CI.
- **Snapshotted, then removed:** each RDS instance, through its final snapshot `alotempo-<env>-hibernate-<YYYYMMDD>` (manual snapshot, kept until deleted on purpose, encrypted with the database's own KMS key). The 35-day automated backups are retained too (`delete_automated_backups = false`) and expire on their own.
- **Removed without snapshot:** Valkey replication groups (the application keeps sessions, cache and queue in PostgreSQL today, so they hold nothing), NAT gateways and their Elastic IPs, ECS services.
- **Order:** hibernating runs in two commits because Terraform cannot both lift deletion protection and delete an instance in one apply, and services must stop before the database goes: (1) `hibernating`: workloads removed (production through one approved release), deletion protection lifted; (2) `hibernated`: database (with final snapshot), cache and NAT removed. Restoring is one commit: `running` plus the snapshot names; the environment stacks restore the database from the snapshot, then the workloads stacks return (staging by CI, production by one approved release).
- **Proof before production:** the full cycle (hibernate, restore, `/up` returns 200) runs on staging first and its timings go into the runbook. Production hibernates only after that cycle passes. The owner confirmed on 2026-12-14 that both databases hold only dummy data, so no data-equivalence check is required; the snapshot is kept because it costs under 1 USD a month and makes the restart a single step.
- **Switch:** `infra/lifecycle.json` (state and snapshot per environment), read by the environment and workloads stacks; terraform tests with a mocked provider cover each state. The variable deletion protection is scanner exception EXC-010.
- KMS keys are never scheduled for deletion while any snapshot, state file or parameter they protect exists. Removing the database does not remove its key: the key resource sits outside the hibernation switch.

### Consequences

- Good: AWS cost falls from about 900 USD a month to about 45 USD a month (runbook has the line items); nothing built is lost; data survives in encrypted snapshots; the restore is a reviewed commit, not a memory exercise; Git stays the single source of truth, and pushes during the pause keep the platform hibernated instead of fighting it.
- Good: the same switch can be used later for staging outside working hours or for a tenant-less disaster-recovery region.
- Bad: restart takes about 1 to 1.5 hours (database restore dominates), with one production approval click. app.alotempo.com and staging.alotempo.com show Cloudflare's "tunnel unavailable" page while paused (no tenant uses them yet).
- Bad: NAT gateways get new public IP addresses after restore. Nothing allow-lists them today; any future carrier or partner IP allow-list must use the media plane's own addresses, not NAT egress.
- Bad: security patches accumulate during a long pause. The restore checklist updates dependencies and base images before production comes back if the pause lasted more than 30 days.
- Neutral: the database endpoint hostname stays the same because the instance identifier is unchanged.

## More information

- Runbook: [hibernation](../runbooks/hibernation.md).
- Related: ADR-0021 (workload accounts), ADR-0022 (data tier), ADR-0023 and ADR-0030 (production approval and release), ADR-0025 (Cloudflare Tunnel), ADR-0026 (security services), ADR-0046 (log retention), ADR-0047 (operations tasks), ADR-0049 (database master sign-in; still valid after restore, as role memberships live in the snapshot).
- Owner approved the pause on 2026-12-14 ("pause everything, including database").
