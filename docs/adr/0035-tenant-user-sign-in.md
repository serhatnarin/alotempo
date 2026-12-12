---
status: accepted
date: 2026-12-13
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0035: Tenant user sign-in, mandatory two-factor authentication and the web front end

## Context and problem statement

Rulebook 03 requires mandatory MFA, Argon2id password hashing and protection against account enumeration; rulebook 10 requires Turkish and English from day one. The agent desktop and admin screens need a front end (architecture plan: Inertia + React + TypeScript).

## Decision outcome

- **Laravel Fortify** provides sign-in, password reset, password change, password confirmation and TOTP two-factor authentication with confirmation and recovery codes. No public registration: tenant admins invite users (later change).
- **Mandatory MFA.** `RequireTwoFactorAuthentication` sends any signed-in user without confirmed two-factor authentication to the setup page; nothing else is reachable. Passkeys (Fortify supports them) follow as a second factor option.
- **Tenant-scoped everything.** Fortify routes run after `IdentifyTenant`, so credentials, reset tokens and rate limits are per tenant; `IdentifyTenant` is placed before `Authenticate` in the middleware priority. Reset tokens get their tenant from the column default `app_current_tenant()`.
- **Argon2id** is the default hash driver.
- **No account enumeration.** A reset request for an unknown address gets the same answer as a known one.
- **Language.** User choice, else tenant default, else browser preference (en/tr). The front end receives `lang/{locale}.json`; a parity test fails when any interface string lacks Turkish.
- **Front end.** Inertia 3 + React 19 + TypeScript (strict), Vite, Tailwind 4, self-hosted Plus Jakarta Sans. Client-side rendering only: the app is behind sign-in, so server-side rendering would add a Node runtime without benefit. Inertia history encryption is on.

### Consequences

- Good: one proven auth stack, every factor and token tenant-scoped, enumeration-safe.
- Bad: TOTP depends on users keeping recovery codes; passkeys will reduce lockouts.
