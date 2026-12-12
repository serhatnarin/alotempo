# Runbook: IAM Identity Center owner setup

Owner: Serhat Narin. Related: [ADR-0027](../adr/0027-human-access-identity-center.md), [ADR-0023](../adr/0023-production-approval-gate.md).

Sign in to the **management account** console, region **Europe (Frankfurt)**, and open IAM Identity Center. These steps change account-wide settings or enter personal data, so the owner performs them.

## 1. Require MFA at every sign-in (once)
Settings → Authentication → Multi-factor authentication → Configure:
- Prompt users for MFA: **Every time they sign in (always-on)**.
- Users can authenticate with: **Security keys and built-in authenticators** and **Authenticator apps**.
- If a user does not yet have a registered MFA device: **Require them to register an MFA device at sign in**.
Save.

## 2. Create your user (once)
Users → Add user: your username, work e-mail and name. Send the e-mail invitation, accept it, set a password and register MFA (passkey or authenticator app).

## 3. Hand over the user ID (done for the owner 2026-12-12)
Users → your user → copy the **User ID** (a GUID). Give it to Claude. It goes into `infra/terraform/identity-center/terraform.tfvars` under `group_members`; it contains no name or e-mail.

## 4. Sign in
Access portal: the URL shown under Settings → Identity source (`https://<identity-store-id>.awsapps.com/start`).

## Access review (quarterly)
- Settings → Authentication still shows always-on MFA.
- Group members match `group_members` in Git; no assignments exist that Terraform does not manage.
