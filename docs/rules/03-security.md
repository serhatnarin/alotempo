# 03 · Security

Baseline: OWASP ASVS Level 2 for the web app and API, OWASP API Security Top 10, CIS benchmarks for hosts. Target certification path: ISO/IEC 27001 and SOC 2 Type II readiness by design.

## Identity and access
- Agents and tenant admins: email + password (Argon2id) with mandatory MFA (TOTP or WebAuthn/passkeys); tenant SSO via SAML 2.0/OIDC as an enterprise feature; SCIM for provisioning on the roadmap.
- Sessions: secure, HttpOnly, SameSite cookies; idle and absolute timeouts; device/session list with remote revoke.
- **RBAC with least privilege**, tenant-scoped roles (Owner, Admin, Supervisor, QA, Agent, Billing, Read-only) and permission-based policies (Laravel Policies/Gates). Permission changes are audited. Platform staff access to tenant data requires a tenant-visible, time-boxed, audited grant.
- API access: OAuth 2.0 client credentials or scoped, hashed, rotatable API tokens; per-token rate limits.

## Secrets
- Stored only in AWS Secrets Manager/SSM (or a vault agreed by ADR). Never in code, `.env` in Git, logs, tickets or chats.
- Tenant third-party credentials (SIP, WhatsApp, CRM) encrypted at rest with per-tenant keys, write-only in the UI, rotatable.
- Secret scanning (GitHub push protection + CI scanner) blocks merges.

## Encryption
- In transit: TLS 1.2+ (1.3 preferred) everywhere, HSTS, SRTP/DTLS-SRTP for media, SIP over TLS with carriers that support it.
- At rest: AWS KMS for databases, volumes, backups, and object storage; per-tenant data keys for recordings/documents; sensitive columns (PII, tokens) with application-level encryption.

## Audit logging
- Append-only, tamper-evident audit log of security-relevant events: logins, MFA changes, role/permission changes, data exports, recording access/playback/download, config changes, billing changes, platform-staff access.
- Each entry: timestamp (UTC), actor, tenant, action, target, IP, user agent, request ID, before/after where safe.
- Tenants can view and export their own audit log. Retention per 04.

## Application security
- Input validation at the edge (Form Requests), output encoding, parameterised queries only, CSRF protection, strict CSP, secure headers, SSRF protection on any outbound URL (webhooks), file-upload scanning and type checks.
- Webhooks out: HMAC-SHA256 signed with timestamp, replay protection, retries with backoff, per-tenant secrets. Webhooks in: signature verification mandatory.
- Rate limiting and abuse controls on auth, OTP, outbound calling and messaging (toll-fraud and SMS-pumping protection, per-tenant spend caps, destination allow-lists).

## Supply chain and vulnerability management
- Dependency, SAST and container scanning in CI; SBOM generated per release; pinned versions and lock files committed.
- Remediation SLA: Critical 48 hours, High 7 days, Medium 30 days, Low next planned cycle.
- Annual external penetration test plus one before general availability; findings tracked to closure.
- Responsible disclosure policy and `security.txt`.
