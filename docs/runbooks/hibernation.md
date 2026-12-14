# Runbook: pausing (hibernating) and restarting alotempo

Owner: Serhat Narin. Decision: [ADR-0051](../adr/0051-project-hibernation.md) (accepted 2026-12-14). The switch is `infra/lifecycle.json`; CI applies it.

The owner confirmed on 2026-12-14 that both databases hold only dummy data, so no data-equivalence check is required. The final snapshot is still taken: it costs well under 1 USD a month and lets the restart reuse the bootstrapped database (roles and IAM sign-in, ADR-0049) instead of a first-release bootstrap.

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
- **Removed:** Valkey (the application keeps sessions, cache and queue in PostgreSQL today, so Valkey holds nothing), NAT gateways, Elastic IPs, ECS services.
- **Never do during the pause:** schedule a KMS key for deletion, delete a snapshot, close an AWS account, let the domain lapse, release the Telnyx number, delete the GitHub repository.

## 3. How the switch works

`infra/lifecycle.json` holds each environment's `state` and `database_snapshot`. The environment stacks (`environments/<env>`) and workloads stacks (`workloads/<env>`) both read it.

| State | Environment stack | Workloads stack |
|---|---|---|
| `running` | Everything, database deletion-protected | All services |
| `hibernating` | Everything; database protection lifted, final snapshot named `database_snapshot` | Nothing (services, task definitions, security groups removed) |
| `hibernated` | No database (RDS writes the final snapshot on delete), no Valkey, no NAT gateways or Elastic IPs; the plan fails if any task still runs in the cluster | Nothing |

Tests: `scripts/terraform-module-tests.sh` (pre-commit and CI) plans every state against a mocked provider. The scanner exception for the variable deletion protection is EXC-010.

## 4. Hibernate (staging first, then production)

1. Note the month-to-date AWS figure in Billing.
2. Commit: `"state": "hibernating"`, `"database_snapshot": "alotempo-<env>-hibernate-<YYYYMMDD>"` and push. Staging services go in the CI run; for production CI hands a release to the pipeline and **the owner approves it** ([production-release](production-release.md)).
3. After the production release has applied, commit `"state": "hibernated"` (same snapshot name) and push. CI deletes the database (final snapshot first), Valkey and NAT gateways. If tasks still run, the plan stops with a clear error and nothing changes.
4. Verify: the snapshot is `available` and encrypted with the environment's database key; no RDS instance, ElastiCache cluster, NAT gateway or Elastic IP remains; CI is green.
5. Record the snapshot in section 7 and in project memory.
6. A week later, check Billing: the daily AWS cost should be about 1.5 USD.

## 5. Restart

1. If the pause lasted more than 30 days: update dependencies, base images and Terraform providers first (normal commits, full pipeline).
2. Commit `"state": "running"` for the environments, keeping `database_snapshot` as it is, and push. The database is created from that snapshot (same endpoint name), with Valkey and NAT gateways; staging services return in the same CI run; production services arrive as one release: **the owner approves it**.
3. `https://staging.alotempo.com/up` and `https://app.alotempo.com/up` return 200 (CI smoke-tests staging).
4. `database_snapshot` stays as it is while running; changing it does not touch a running database. The next hibernation names a new snapshot.
5. Delete the old hibernation snapshot 30 days after a successful restart, by a commit that records it in section 7.

Expected time from the restore commit to a working production: about 1 to 1.5 hours (CI checks about 15 minutes, database restore 20 to 40 minutes, cache about 15 minutes in parallel, workloads and the production release about 15 minutes). The owner's part is one approval.

## 6. Rehearsal results

To be filled in by the staging rehearsal (hibernate, restore, hibernate again): durations, CI run links, anything that surprised us.

## 7. Hibernation log

| Date | Environment | Snapshot | By | Restored |
|---|---|---|---|---|
| | | | | |
