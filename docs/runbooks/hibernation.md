# Runbook: stopping (decommissioning or hibernating) and restarting alotempo

Owner: Serhat Narin. Decision: [ADR-0051](../adr/0051-project-hibernation.md). The switch is `infra/lifecycle.json`; CI applies it. Nothing is changed by hand in a console.

## 0. Owner decisions

- 2026-12-14: put the project on hold; stop server charges; pause everything including the databases, which hold only dummy data.
- 2026-12-15: **stop completely and keep only a backup of the built files.** So both environments are **decommissioned**: their databases are discarded (no snapshot), and everything in the environment stacks is destroyed after the built files are archived. Hibernation (section 6) stays available for a future pause where a one-hour restart matters more than the last ~40 USD a month.

## 1. What bills, and what remains

Estimates from the deployed Terraform and AWS Frankfurt on-demand prices (730 h a month). The real bill is checked in Billing before and a week after.

| Item | Running, USD/month | Decommissioned, USD/month |
|---|---:|---:|
| RDS PostgreSQL Multi-AZ (production db.m7g.large 100 GB, staging db.t4g.medium 50 GB) | ~442 | 0 (deleted, no snapshot) |
| Valkey (2 + 2 nodes) | ~126 | 0 |
| NAT gateways and Elastic IPs (2 + 1) | ~125 | 0 |
| Fargate (web and tunnel connectors, both environments) | ~100 | 0 |
| CloudWatch, flow logs, Secrets Manager, SSM | ~33 | 0 (deleted with the stacks) |
| KMS keys of the environments (~16) | ~16 | 0 (scheduled for deletion, 30-day window; AWS does not charge keys pending deletion) |
| ECR images, release bucket, release pipeline | ~6 | 0 (images archived first, see section 2) |
| Security baseline (CloudTrail organisation trail, GuardDuty, Security Hub, Config, Access Analyzer) and its log archive | ~60 | ~5 (little to watch; **kept on purpose**, see below) |
| Terraform state bucket and its key (management account) | ~1 | ~1 |
| **AWS total** | **~900** | **~6** |

Kept on purpose:

- **AWS Organization, the five accounts, IAM Identity Center, account baseline (deploy roles, boundaries), Terraform state.** Free or pennies. Closing accounts is irreversible and would turn a restart into a rebuild of the organisation, guardrails and access.
- **Security baseline.** The accounts still exist and hold roles that could be misused; GuardDuty and CloudTrail are what would notice (for example stolen keys used for crypto-mining). With nothing deployed they cost a few dollars. The CloudTrail log archive is under S3 Object Lock (compliance mode, 730 days) and cannot be deleted early by anyone anyway.

Outside AWS:

| Item | Cost | Plan |
|---|---|---|
| Domain alotempo.com (Cloudflare Registrar, at cost) | ~11 USD/year | **Keep, auto-renew on.** A lapsed domain can be taken by anyone. |
| Cloudflare account, zone, public website (Workers) | 0 (free plan) | Keep. The calculator site stays online. Tunnels and the app DNS records go with the stacks. |
| GitHub repository, Actions and the archive release | 0 | Keep. Never delete the repository: it is the backup. |
| Telnyx number +1 843 633 8875 | ~1 USD/month | Owner's choice. Keeping it avoids redoing KYC; releasing it stops the last carrier charge. |
| Twilio account (compliance profile, no numbers) | 0 | Keep; nothing recurring. |
| ElevenLabs (owner's own plan; also used by the Glambils demo) | owner's plan | Owner's choice; not an alotempo infrastructure cost. |

## 2. What is kept as the backup

- **Git** (GitHub `serhatnarin/alotempo`): all source, infrastructure code, ADRs, runbooks, brand files.
- **Archive release** `archive-<date>-<commit>` in the same repository, created by CI job `archive-built-files` before anything is destroyed: every container image exactly as built or mirrored (`docker load` restores them), the public website build, a full Git bundle and `SHA256SUMS`.
- **Project files** (Drive and the project's shared folder): business documents, brand bundle.
- Not kept, by owner decision: database contents (dummy data), environment logs (an exception to ADR-0046 recorded in ADR-0051; they held no personal data), the application key (a new one is generated on restart; nothing encrypted with the old one survives).

## 3. Decommission (owner-approved 2026-12-15)

1. Commit A: `"state": "hibernating"`, `"database_snapshot": null` for staging and production; push. CI:
   - removes the staging services; hands production a release that removes its services: **owner approves it** ([production-release](production-release.md));
   - lifts database deletion protection, sets the databases to discard on delete (no final snapshot, no retained backups), allows the repositories and release buckets to be emptied;
   - job `archive-built-files` publishes the archive release.
2. Check: production release applied (no tasks in either cluster), archive release present with all assets and checksums.
3. Commit B: `"state": "decommissioned"` for both environments, and remove `prevent_destroy` from the two release buckets in `modules/release-pipeline/storage.tf` (it would otherwise block the destroy); push. CI destroys `environments/staging` then `environments/production` as a whole; the workloads stacks plan no resources; image builds, smoke tests and release hand-over skip themselves.
4. Verify in each workload account: no RDS, ElastiCache, NAT gateway, Elastic IP, ECS cluster, ECR repository or VPC (the AWS provider removes GuardDuty's managed VPC endpoint during destroy); KMS keys `PendingDeletion`; CI green.
5. A week later, Billing should show about 0.2 USD a day.

## 4. Restart from decommissioned (about half a day, two approvals)

1. If the stop lasted more than 30 days, update dependencies, base images and providers first (normal commits).
2. Put `prevent_destroy` back on the release buckets; set both environments to `"running"` with `"database_snapshot": null`; set `database_admin_sign_in = "password"` in both `environments/*/main.tf` (a new database's first release, ADR-0049); push. CI rebuilds both environments (databases and caches take 20 to 40 minutes), builds the images, deploys staging and hands production its first release: **owner approves it**.
3. After that release succeeds, set `database_admin_sign_in = "iam"` in both environments and push (ADR-0049); the next production release needs one more approval.
4. Re-create tenants and staff access (platform console, ADR-0048) as on first launch.

## 5. Restart from the archive alone

If the GitHub repository were ever lost: `git clone alotempo-repository.bundle`, push it to a new private repository, then follow section 4. `docker load` restores the archived images if a rebuild from source is not wanted.

## 6. Hibernation (the faster-to-restart alternative)

For a pause where a one-hour restart matters: `"hibernating"` with `"database_snapshot": "alotempo-<env>-hibernate-YYYYMMDD"`, then `"hibernated"`. The database is kept as that snapshot; keys, logs, images and the release pipeline stay (~45 USD a month). Restart: `"running"` with the same snapshot name; the database is restored from it (about 1 to 1.5 hours, one production approval). A hibernated plan fails if tasks still run.

## 7. Log

| Date | Environment | Action | Archive / snapshot | By |
|---|---|---|---|---|
| 2026-12-14 | staging | Workloads destroyed (16 resources), state hibernating, database discarded | archive-2026-12-14-d3a0b2b352b2 (GitHub release), no DB snapshot | CI run 49400265854 (commit 1e591d8, d3a0b2b) |
| 2026-12-15 | production | Workloads destroyed (16 resources) through release c638591a, approved in CodePipeline | same archive, no DB snapshot | Claude for Serhat Narin (owner asked 2026-12-15) |
| 2026-12-15 | staging | Environment stack destroyed (125 resources), state decommissioned | same archive | CI run 49484845871 (commit b362ea9) |
| 2026-12-15 | production | Environment stack destroyed (169 resources), state decommissioned | same archive | CI run 49484845871 (commit b362ea9) |
