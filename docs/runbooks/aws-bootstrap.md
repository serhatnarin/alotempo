# Runbook: AWS bootstrap (one-time, owner)

Who: the owner, signed in to the SellTickets Ltd management account (135263545238).
When: once, after the AWS Organization exists (created 2026-12-12, `o-1i50ahzuh6`).
What it does: deploys `infra/bootstrap/management-account.yaml`, which creates
- an encrypted, versioned S3 bucket and KMS key for Terraform state;
- the GitHub OIDC identity provider (unless one already exists);
- the role `alotempo-github-terraform-management`, usable only by GitHub Actions on `main` of this repository, with no long-lived keys.

The role can manage the Organization, IAM Identity Center and alotempo member accounts. It has **no** EC2, RDS, S3 (other than the state bucket) or other workload permissions, so the existing workloads in the management account are out of its reach.

## Steps
1. In the console, switch the region (top right) to **Europe (Frankfurt) eu-central-1**.
2. Open **CloudFormation** > **Create stack** > **With new resources (standard)**.
3. Choose **Upload a template file**, select `management-account.yaml`, click **Next**.
4. Stack name: `alotempo-bootstrap`. Keep all parameters as they are. Click **Next**, then **Next**.
5. Tick **I acknowledge that AWS CloudFormation might create IAM resources with custom names**, then **Submit**.
6. Wait until the status is `CREATE_COMPLETE` (about 2 minutes).

If the stack fails with an error that the provider `token.actions.githubusercontent.com` already exists: delete the failed stack, repeat, and set **CreateGitHubOidcProvider** to `false` in step 4.

## Rollback
Delete the stack. The state bucket, KMS key and OIDC provider are retained on purpose (state must never be lost); delete them manually only after Terraform has destroyed everything it manages.
