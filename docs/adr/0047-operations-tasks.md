---
status: accepted
date: 2026-12-13
deciders: Claude (delegated engineering authority, 2026-12-12)
---

# ADR-0047: Run administrative commands as audited one-off tasks

## Context and problem statement

Some platform work has no screen yet: provisioning a tenant (`tenant:provision`) and verifying a tenant's audit chain (`audit:verify`). The web application runs on Fargate with no shell access (no ECS Exec, no bastion, read-only root filesystem), which we keep: interactive access to a production-like task would bypass review and audit. We need a repeatable, recorded way to run a small set of commands against staging, without widening anyone's database rights.

## Considered options

1. ECS Exec into a running web task.
2. A bastion host with database access.
3. A manually started GitHub Actions workflow with inputs that runs one allow-listed artisan command as a one-off task of the web service.
4. Operations requests committed as files: each new JSON file under `infra/ops/requests/<environment>/` is one allow-listed command, run once by a workflow on push as a one-off task of the web service.

## Decision outcome

Chosen option: **4** (workflow `ops-task`, `infra/ops/request-to-command.py`, `infra/ops/run-app-command.sh`). Option 3 fails the supply-chain rule that workflow runs take no user parameters (Checkov CKV_GHA_7), and a request in Git is reviewed, signed and kept like code.

- The command list is fixed in `request-to-command.py`; every argument is validated against a strict pattern (by a pre-commit hook and again by the workflow) and passed as separate arguments, never through a shell string.
- The task uses the running web service's own task definition, network and application database role (no BYPASSRLS, no schema-owner or master credentials), so it can do nothing the application itself cannot.
- Only people who can push to `main` can add a request; the file and its signed commit are the record of who asked for what, and the application writes its own audit events. A failed run is retried by re-running the workflow; requests are never edited after they ran.
- Requests live in Git history forever, so they must never carry personal data. Inviting a tenant's first owner (which needs an e-mail address) therefore goes through the platform administration screens, not through this workflow.
- Staging only. Production commands will run through the same mechanism behind the production approval step (ADR-0023) when the first one is needed.

### Consequences

- Good: no standing shell or database access; every run reviewed by allow-list and recorded twice; same code path and rights as the application.
- Bad: each new command needs a workflow change; a run takes a few minutes (task start-up).
