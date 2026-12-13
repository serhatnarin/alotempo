---
status: accepted
date: 2026-12-13
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0038: Tenant roles and permission-based authorisation

## Context and problem statement

Rulebook 03 asks for tenant-scoped roles (Owner, Admin, Supervisor, QA, Agent, Billing, Read-only) with least privilege, permission-based policies and audited permission changes. Call centres differ, so the role set may later become configurable per tenant without rewriting checks.

## Decision outcome

- **Permissions are the unit of authorisation.** `App\Authorization\Permission` lists them (`users.manage`, `recordings.listen`, `calls.monitor` and so on). Every gate, policy and controller check names a permission, never a role. Each permission is registered as a Laravel gate.
- **Roles are code-defined permission sets** (`App\Authorization\Role`); a user's permissions are the union of their roles. Owner holds every permission; only Owner can grant or remove Owner. Custom per-tenant roles, if a tenant needs them, become data later without changing any check.
- **Assignments** live in `role_assignments` (forced row-level security). A composite foreign key `(tenant_id, user_id) → users(tenant_id, id)` makes it impossible to point an assignment at another tenant's user, even with a bug.
- **One write path**, `AssignRoles::sync`: serialised per tenant with an advisory lock; refuses actors without `roles.assign`; keeps at least one Owner; nobody removes their own Owner role; writes an `rbac.roles.changed` audit event (ADR-0037) in the same transaction.
- **Front end** receives the user's permission list only to show or hide controls; the server checks every action.

### Consequences

- Good: least privilege by default, checks independent of role naming, isolation enforced by the database.
- Bad: role definitions change by release, not by tenant self-service; acceptable until a tenant needs custom roles.
