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

## One-time Organization setting
Service control policies must be enabled once on the Organization root before Terraform can attach the alotempo guardrails:

```
aws organizations enable-policy-type --root-id r-1951 --policy-type SERVICE_CONTROL_POLICY
```

This only makes the feature available; AWS attaches its default allow-all policy everywhere, so existing workloads are unaffected. alotempo guardrails attach to the `alotempo` OU only, and SCPs never apply to the management account.

## Updating the stack
Changes to `management-account.yaml` are applied by the owner (or Claude acting in the owner's console session) with:

```
aws cloudformation deploy --region eu-central-1 --stack-name alotempo-bootstrap --template-file management-account.yaml --capabilities CAPABILITY_NAMED_IAM --tags project=alotempo \
  --parameter-overrides GitHubRepository=serhatnarin@4801794/alotempo@1493516047
```

`deploy` reuses the previous value of any parameter not overridden, so pass changed parameters explicitly. Verify the file's SHA-256 against the committed version before deploying. The CI role can never change this stack (it has no CloudFormation or IAM write permissions) by design.

## Rollback
Delete the stack. The state bucket, KMS key and OIDC provider are retained on purpose (state must never be lost); delete them manually only after Terraform has destroyed everything it manages.
