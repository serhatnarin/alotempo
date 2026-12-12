---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0018: Identity

## Context and problem statement

OWASP ASVS L2, mandatory MFA, enterprise SSO.

## Considered options

1. Build on Laravel Fortify/Sanctum with WebAuthn and TOTP, SAML/OIDC via vetted packages
2. External identity provider (Cognito, Auth0)

## Decision outcome

Chosen option: option 1 for tenant users (passkeys preferred, TOTP fallback, Argon2id, SAML/OIDC SSO, SCIM later); Platform Console behind Cloudflare Access with hardware-key MFA in addition.

### Consequences

- Good: no per-user identity vendor cost; full control over tenant-scoped RBAC.
- Bad: we own security-critical code; covered by tests, pen tests and ASVS checks.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
