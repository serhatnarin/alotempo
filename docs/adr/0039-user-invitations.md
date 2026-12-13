---
status: accepted
date: 2026-12-13
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0039: People management and e-mail invitations

## Context and problem statement

Tenants need to add agents, supervisors and administrators themselves, and the platform needs a safe way to create each tenant's first owner. Passwords must never be chosen or sent by someone else, and every person must set up two-factor authentication (ADR-0035).

## Decision outcome

- **Invitations, not accounts created by others.** A person with `users.manage` invites a name, an e-mail address, a language and roles. Granting roles at invite time follows the same rules as changing roles (ADR-0038): only owners can invite owners.
- **One-time links.** The link carries 64 random alphanumeric characters (about 380 bits); only its SHA-256 is stored. Links are valid for 7 days, work once (row lock at acceptance), live on the tenant's own hostname and are refused on any other tenant's host. Re-inviting an address withdraws its open invitation; invitations can be withdrawn.
- **Acceptance** asks for a name and a password (rulebook password rules), creates the user with the invited roles, signs them in and sends them straight to two-factor setup.
- **First owner** of a tenant: `php artisan tenant:invite-owner <slug> <email> <name>` (platform operation, run as a one-off task). The link is only e-mailed, never printed or logged. A `SECURITY DEFINER` function resolves an active tenant by slug before one is bound, mirroring hostname resolution.
- **Audit:** invitation sent, withdrawn and accepted, plus the role change, are audit events (ADR-0037).
- **E-mail** is sent through the platform mailer in the invitee's language (Turkish or English). Delivery infrastructure is a separate decision (ADR-0040).

### Consequences

- Good: no shared passwords; least privilege from the first sign-in; tenant isolation holds for links, people and invitations (tests cover cross-tenant access).
- Bad: adding someone depends on working e-mail delivery; until it is live in an environment, that environment cannot invite people.
