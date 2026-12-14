# Security scanner exception register

Owner decision 2026-12-12 (Serhat Narin): static-analysis findings may be
suppressed only through this register. An entry is allowed only when the
finding clashes with an AWS limitation or a deliberate, documented design,
never to make a build pass.

Rules:
- Each suppression in code carries its register ID (`EXC-NNN`) in the
  suppression comment; `scripts/check-scanner-exceptions.py` (pre-commit and
  CI) fails if a suppression has no entry here, an entry is unused, the check
  ID or file differs, or the review date has passed.
- The owner approves every new entry before it is pushed. Claude proposes
  the entry with reason and compensating control.
- At the review date the entry is re-examined; it is removed as soon as the
  limitation or design reason no longer holds.

| ID | Check | File | Resource | Reason | Compensating control | Approved | Review by |
|---|---|---|---|---|---|---|---|
| EXC-001 | CKV_AWS_18 | infra/bootstrap/management-account.yaml | AccessLogBucket | It is the S3 access-log destination; logging it to itself would recurse. | Versioned, public access blocked, TLS-only policy, 2-year lifecycle; CloudTrail records bucket API calls. | Serhat Narin 2026-12-12 | 2027-06-12 |
| EXC-002 | CKV_AWS_145 | infra/bootstrap/management-account.yaml | AccessLogBucket | AWS delivers S3 server access logs only to SSE-S3 encrypted buckets. | SSE-S3 enforced; holds access metadata only, never tenant data. | Serhat Narin 2026-12-12 | 2027-06-12 |
| EXC-003 | CKV_AWS_145 | infra/terraform/modules/log-archive/access-logs.tf | aws_s3_bucket.access_logs | AWS delivers S3 server access logs only to SSE-S3 encrypted buckets. | SSE-S3 enforced; holds access metadata only; TLS-only policy; separate log-archive account. | Serhat Narin 2026-12-12 | 2027-06-12 |
| EXC-004 | CKV_AWS_144 | infra/terraform/modules/log-archive/access-logs.tf | aws_s3_bucket.access_logs | Only eu-central-1 is allowed (ADR-0026); a second region arrives with disaster recovery. | S3 stores across three Availability Zones; versioning; separate account. | Serhat Narin 2026-12-12 | 2027-06-12 |
| EXC-005 | CKV_AWS_144 | infra/terraform/modules/log-archive/main.tf | aws_s3_bucket.cloudtrail | Only eu-central-1 is allowed (ADR-0026); a second region arrives with disaster recovery. | Object Lock compliance mode 730 days; log-file validation; three-AZ storage; separate account. | Serhat Narin 2026-12-12 | 2027-06-12 |
| EXC-006 | CKV_AWS_144 | infra/terraform/modules/log-archive/main.tf | aws_s3_bucket.config | Only eu-central-1 is allowed (ADR-0026); a second region arrives with disaster recovery. | Versioning; three-AZ storage; separate account; Config can re-deliver snapshots. | Serhat Narin 2026-12-12 | 2027-06-12 |
| EXC-007 | CKV_AWS_145 | infra/terraform/modules/release-pipeline/storage.tf | aws_s3_bucket.access_logs | AWS delivers S3 server access logs only to SSE-S3 encrypted buckets. | SSE-S3 enforced; holds access metadata of the release bucket only; TLS-only policy; versioned; 2-year lifecycle. | Serhat Narin 2026-12-12 | 2027-06-12 |
| EXC-008 | CKV_AWS_144 | infra/terraform/modules/release-pipeline/storage.tf | aws_s3_bucket.access_logs | Only eu-central-1 is allowed (ADR-0026); a second region arrives with disaster recovery. | S3 stores across three Availability Zones; versioning; organization CloudTrail records bucket API calls. | Serhat Narin 2026-12-12 | 2027-06-12 |
| EXC-009 | CKV_AWS_144 | infra/terraform/modules/release-pipeline/storage.tf | aws_s3_bucket.release | Only eu-central-1 is allowed (ADR-0026); a second region arrives with disaster recovery. | KMS-encrypted, versioned, three-AZ storage; bundles are reproducible from Git and the registry; state recoverable from versions. | Serhat Narin 2026-12-12 | 2027-06-12 |
| EXC-010 | CKV_AWS_293 | infra/terraform/modules/database/main.tf | aws_db_instance.this | Hibernation (ADR-0051) deletes the instance after a final snapshot; RDS refuses to delete a protected instance, so protection follows the lifecycle state. | Protection is on whenever the database is running; it is lifted only by a reviewed commit setting "hibernating" in infra/lifecycle.json, the final snapshot is mandatory (skip_final_snapshot = false, named by the lifecycle), automated backups are retained, and terraform tests assert the behaviour. | APPROVAL_PENDING | 2027-06-14 |
