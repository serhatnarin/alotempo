---
status: accepted
date: 2026-12-13
deciders: Claude (delegated engineering authority, 2026-12-12)
---

# ADR-0048: Platform administration console signed in through IAM Identity Center

## Context and problem statement

SellTickets staff must create call centres (tenants), invite each one's first owner by e-mail and, later, manage allowances and invoicing (the "god-admin" panel in the product scope). Today these are artisan commands. An owner invitation needs an e-mail address, which must not go into Git or CI run history (ADR-0047), so it needs a screen. Platform staff are not tenant users: they must never appear in a tenant's user list, must not be able to sign in on a tenant host, and their access to tenant data must be audited and visible to the tenant (rulebook 03).

## Considered options

1. Staff as users of a special "platform" tenant, signing in with the tenant sign-in.
2. A separate staff account store in the application with its own passwords and two-factor codes.
3. A separate console host whose staff sign in with SAML 2.0 through the organisation's IAM Identity Center (already holding the owner's identity with always-on MFA, ADR-0027).

## Decision outcome

Chosen option: **3**.

- **Host.** The console answers only on its own host (`PLATFORM_ADMIN_HOST`, for example `admin.alotempo.com`); tenant routes never answer there and console routes never answer on a tenant host. Its session cookie is host-only, separate from tenant sessions.
- **Identity.** Staff sign in through a customer-managed SAML 2.0 application in IAM Identity Center. Identity Center enforces MFA and offboarding in one place; the application stores no staff passwords or second factors. Only users or groups assigned to that application can sign in, and the application additionally requires the opaque Identity Center user ID to be on its own allow-list (`platform_staff`), so an assignment mistake alone grants nothing. Staff are referenced in configuration only by that opaque ID, never by e-mail.
- **SAML.** `onelogin/php-saml` 4.x (maintained SAML toolkit), SP-initiated only, signed assertions required, the IdP certificate and endpoints are configuration (SSM platform parameters), replay protection by assertion ID, sessions limited to 8 hours absolute and 30 minutes idle.
- **Actions.** First screens: list tenants, create a tenant, invite its first owner. Every staff action writes a platform audit event, and every action on a tenant also writes an event into that tenant's own audit log (actor = platform staff), so tenants see platform access.
- **Database.** Console actions use the application role and the same tenant-binding rules as the tenant app (no BYPASSRLS); tenant creation and slug lookup use the existing definer functions.
- **Setup.** The Identity Center application is created once in the console (no API covers custom SAML metadata); the runbook `docs/runbooks/platform-console-identity.md` lists the steps and the values from Terraform outputs.

### Consequences

- Good: no staff credentials in the app; MFA and leavers handled centrally; tenants see platform access; e-mail addresses stay out of Git and CI.
- Bad: one manual Identity Center setup per environment; a dependency on a SAML library, pinned and covered by tests with a test IdP.
