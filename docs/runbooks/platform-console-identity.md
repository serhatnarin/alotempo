# Platform console: Identity Center application and staff access

Use when setting up the platform administration console (ADR-0048) in an environment, rotating its signing certificate, or allowing or removing a staff member.

The console answers only on its own host (`PLATFORM_ADMIN_HOST`, for example the staging admin host) and only once all four `PLATFORM_*` values are set; otherwise every console path returns 404. Staff sign in only through IAM Identity Center with MFA. A person needs **both** an assignment to the console application in Identity Center **and** an entry on the `platform_staff` allow-list.

## 1. Create the SAML application in Identity Center (once per environment)

Done by the owner (or an operator) in the security account, which is the delegated administrator for Identity Center, region eu-central-1.

1. IAM Identity Center console > **Applications** > **Customer managed** tab > **Add application**.
2. **I have an application I want to set up** > **SAML 2.0** > **Next**.
3. Display name `alotempo console (staging)` or `alotempo console (production)`.
4. Under **IAM Identity Center metadata**, note:
   - the **IAM Identity Center sign-in URL** (becomes `PLATFORM_SAML_IDP_SSO_URL`),
   - the **IAM Identity Center SAML issuer URL** (becomes `PLATFORM_SAML_IDP_ENTITY_ID`),
   - download the **IAM Identity Center certificate**; its base64 body without the `BEGIN`/`END` lines becomes `PLATFORM_SAML_IDP_CERTIFICATE`.
5. **Application properties**: application start URL `https://<console host>/saml/login`, session duration 1 hour.
6. **Application metadata** > **Manually type your metadata values**:
   - Application ACS URL: `https://<console host>/saml/acs`
   - Application SAML audience: `https://<console host>/saml/metadata`
   (Both are also in `https://<console host>/saml/metadata` once the console is configured.)
7. **Submit**, then **Actions** > **Edit attribute mappings**:
   - `Subject` → `${user:subject}`, format **persistent** (the opaque Identity Center user ID; never e-mail).
   - Add `name` → `${user:name}`, format **unspecified** (display name shown in the console; optional).
8. **Assigned users and groups** > assign the group `alotempo-platform-staff` (create it in the Identity Center Terraform stack first; never assign individuals by hand).

## 2. Give the values to the environment

The four values are not secrets (the certificate is public), but they are environment configuration and live in SSM, never in Git:

| Parameter | Value |
| --- | --- |
| `/alotempo/<env>/platform/admin-host` | console host name |
| `/alotempo/<env>/platform/saml-idp-entity-id` | issuer URL from step 1.4 |
| `/alotempo/<env>/platform/saml-idp-sso-url` | sign-in URL from step 1.4 |
| `/alotempo/<env>/platform/saml-idp-certificate` | certificate body from step 1.4 |

The web service reads them at start; roll the service after a change (staging: the next CI apply; production: the release pipeline).

## 3. Allow a staff member

1. Find the person's **User ID** in Identity Center > **Users** > the user (a UUID-like value). Never use their e-mail.
2. Commit an operations request (ADR-0047), for example `infra/ops/requests/staging/2026-12-13-allow-staff.json`:
   ```json
   {"command": "platform:staff", "arguments": {"action": "allow", "user": "<Identity Center user id>"}}
   ```
3. Push. The ops-task run summary shows `Allowed staff <id>.`
4. The person opens `https://<console host>/console` and signs in through Identity Center.

To remove someone: the same request with `"action": "disable"`, and remove them from the Identity Center group. Disabling ends their current console session on their next request. Staff are never deleted, because the audit trail refers to them.

## 4. Troubleshooting

| Symptom | Cause |
| --- | --- |
| Every console path is 404 | Host does not match `PLATFORM_ADMIN_HOST`, or one of the four values is empty. |
| The refusal page (403) and platform audit `platform.sign_in.refused` with reason `not_allowed` | The person is not on the allow-list, or the `Subject` mapping is not `${user:subject}` persistent (then the ID received differs from the one allowed). |
| Same page, reason `disabled` | The staff member was disabled. |
| Same page, `platform.sign_in.rejected` | The response failed validation: wrong certificate (rotated?), audience or ACS URL mismatch, clock skew, expired, replayed, or the sign-in was started in another browser. The application log line `Platform console sign-in rejected.` names the reason. |

## 5. Certificate rotation

Identity Center lets you add a new certificate before the old one expires. Add it, put its body into `/alotempo/<env>/platform/saml-idp-certificate`, roll the service, make it the active certificate, then remove the old one. Sign-ins fail in between only if the order is reversed.

## 6. Review

Quarterly, with the Identity Center access review: compare the allow-list (`platform_staff`, active rows) with the `alotempo-platform-staff` group and disable anyone who should no longer have access.
