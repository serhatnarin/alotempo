# Runbook: pausing (hibernating) and restarting alotempo

Owner: Serhat Narin. Decision: [ADR-0051](../adr/0051-project-hibernation.md) (proposed). Status: **plan, not executed**. Nothing in AWS, Cloudflare or any vendor changes until the owner approves.

Use this when the project goes on hold and the hourly-billed infrastructure must stop, and again when it restarts.

## 1. What bills today, and what it costs paused

Estimates from the deployed Terraform and AWS Frankfurt on-demand prices (2026-12-12 price list, 730 h a month). The actual bill is checked in Billing → Bills before step 3 and after step 5.

| Item | Running now, USD/month | Hibernated, USD/month | What happens to it |
|---|---:|---:|---|
| Production RDS PostgreSQL db.m7g.large Multi-AZ, 100 GB | ~320 | <1 | Final snapshot, instance removed |
| Production Valkey 2 × cache.t4g.medium | ~84 | 0 | Removed (queues drained first) |
| Production NAT gateways 2 + Elastic IPs | ~83 | 0 | Removed |
| Production Fargate (web 2 tasks, tunnel connectors 2 tasks) | ~50 | 0 | Services removed |
| Staging RDS db.t4g.medium Multi-AZ, 50 GB | ~122 | <1 | Final snapshot, instance removed |
| Staging Valkey 2 × cache.t4g.small | ~42 | 0 | Removed |
| Staging NAT gateway 1 + Elastic IP | ~42 | 0 | Removed |
| Staging Fargate (web 2, connectors 2) | ~50 | 0 | Services removed |
| CloudWatch (logs, metrics, alarms, RDS monitoring), VPC flow logs | ~30 | ~3 | Log groups kept (1 year, ADR-0046); little new data |
| KMS keys (~20 across all accounts) | ~20 | ~20 | **Kept**: they decrypt snapshots, state, secrets and logs |
| Secrets Manager, SSM parameters | ~3 | ~1 | Kept (RDS-managed master secrets go with the instances) |
| Security baseline (CloudTrail, GuardDuty, Security Hub, Config, Access Analyzer) | ~60 | ~12 | Kept; cost follows the number of resources and events |
| S3 (Terraform state, release bucket, log archive), ECR images, retained automated backups | ~5 | ~6 | Kept |
| Release pipeline (CodePipeline V2, CodeBuild) | ~1 | 0 | Kept; bills only while running |
| **AWS total** | **~900** | **~45** | |

Outside AWS:

| Item | Cost | Plan |
|---|---|---|
| Domain alotempo.com (Cloudflare Registrar, at cost) | ~11 USD/year | **Keep, auto-renew on.** A lapsed domain can be taken by anyone. |
| Cloudflare account, zone, tunnels, DNS, public website (Workers) | 0 (free plan) | Keep. The calculator site stays online. |
| GitHub repository and Actions | 0 while nobody pushes | Keep. Never delete or archive the repository. |
| Telnyx number +1 843 633 8875 | ~1 USD/month | Keep: verified account, number and SIP connection took a day of KYC. Keep a small positive balance so the number is not released. |
| Twilio account (compliance profile, no numbers) | 0 | Keep; nothing recurring. |
| ElevenLabs (owner's own Pro plan; also used by the Glambils demo) | owner's plan | Owner's choice. Not an alotempo infrastructure cost. Hold the Enterprise quote conversation if it has not started. |
| Vonage | 0 | Locked; nothing to do. |

## 2. What is kept, snapshotted and removed

- **Never removed:** AWS Organization and all five accounts (closing an account is irreversible after 90 days), Identity Center users and groups, all KMS keys, Terraform state, Secrets Manager, SSM parameters (the application key `APP_KEY` decrypts encrypted columns such as wrap-up notes), VPCs and security groups, ECS clusters and task definitions, ECR images, log groups, log archive, release pipeline, SES identities, Cloudflare tunnels and DNS.
- **Snapshotted, then removed:** each RDS instance → manual snapshot `alotempo-<env>-hibernate-<YYYYMMDD>`. Manual snapshots never expire. The 35-day automated backups stay too and expire on their own.
- **Removed:** Valkey (cache, sessions, queues), NAT gateways, Elastic IPs, ECS services.
- **Never do during the pause:** schedule a KMS key for deletion, delete a snapshot, close an AWS account, let the domain lapse, release the Telnyx number, delete the GitHub repository.

## 3. Before the first hibernation (one-off engineering work)

Implemented and pushed as normal commits after approval, each through the full pipeline:

1. `lifecycle_state` variable (`running` | `hibernating` | `hibernated`, validated) and `restore_snapshot` variable in `modules/environment` and the `environments/{staging,production}` stacks; RDS instance, Valkey replication group, NAT gateways and Elastic IPs and the RDS alarms take `count` from it; KMS keys, users, subnet groups, parameter groups and security groups stay outside it. RDS `deletion_protection` is on only in `running`; `final_snapshot_identifier` carries the date; `snapshot_identifier` takes `restore_snapshot`.
2. The same switch in `modules/workloads`: ECS services and the migration trigger exist only in `running`.
3. CI order: when the state is not `running`, the workloads jobs run before the environment jobs.
4. Ops task `data:fingerprint` (ADR-0047 allow-list): row counts per table plus `audit:verify` for every tenant, output to the run summary without data values. It runs before hibernation and after restore, and the two outputs must match.
5. Tests: Terraform `validate` and `plan` checks for each state in CI, permission-contract entries for the release roles (`rds:RestoreDBInstanceFromDBSnapshot`, snapshot describe and delete-protection calls), checkov clean.
6. **Staging rehearsal:** hibernate staging, restore it, compare fingerprints, `/up` returns 200; record the measured times in section 6.

## 4. Hibernate (per environment; staging first, production after the rehearsal)

1. Confirm in Billing that the expected items are running; note the month-to-date figure.
2. Run the `data:fingerprint` ops task; keep the run link.
3. Commit `lifecycle_state = "hibernating"` for the environment and push. CI removes the staging services; for production CI hands a release to the pipeline: **owner approves it** (see [production-release](production-release.md)). Horizon drains its queues before the web service stops.
4. Commit `lifecycle_state = "hibernated"` and push. CI deletes the RDS instance (RDS writes the final snapshot first), Valkey and NAT gateways.
5. Verify: snapshot `alotempo-<env>-hibernate-<date>` is `available` and encrypted with the environment's database key; no RDS, ElastiCache, NAT gateway or Elastic IP remains in the account; CI is green.
6. Record the snapshot name in this runbook's log (section 7) and in project memory.
7. A week later, check Billing → Bills: daily AWS cost should be about 1.5 USD.

## 5. Restart

1. If the pause lasted more than 30 days: update dependencies, base images and the Terraform providers first (normal commits, full pipeline), so production does not come back with known vulnerabilities.
2. Commit `lifecycle_state = "running"` and `restore_snapshot = "alotempo-<env>-hibernate-<date>"` for staging and production and push.
3. CI: environment stacks restore each database from its snapshot (same endpoint name), recreate Valkey and NAT gateways; staging workloads return automatically; production workloads arrive as one release: **owner approves it**.
4. Run `data:fingerprint` again; it must match the run from section 4 step 2. `https://staging.alotempo.com/up` and `https://app.alotempo.com/up` return 200.
5. `restore_snapshot` stays set while running (changing it would rebuild the database). It changes only at the next hibernation.
6. Keep the hibernation snapshots for 30 days after a successful restart, then delete them by commit-recorded decision.

Expected time from the restore commit to a working production: about 1 to 1.5 hours (CI checks ~15 min, database restore 20 to 40 min, cache ~15 min in parallel, workloads and release ~15 min). Your part: one approval click.

## 6. Rehearsal results

To be filled in by the staging rehearsal (section 3 step 6): hibernate duration, restore duration, fingerprint comparison, CI run links.

## 7. Hibernation log

| Date | Environment | Snapshot | By | Restored |
|---|---|---|---|---|
| | | | | |
