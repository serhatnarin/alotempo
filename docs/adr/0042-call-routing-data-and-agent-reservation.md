---
status: accepted
date: 2026-12-13
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0042: Call routing data and agent reservation

## Context and problem statement

ADR-0007 puts call control and ACD in a Go service that reads tenant configuration from PostgreSQL and drives FreeSWITCH over the Event Socket. ADR-0041 fixed the signalling contract: every call reaches call control through FreeSWITCH, and call control sends calls back to an edge node with `X-Alotempo-Target: agent` (request URI = agent user id) or `X-Alotempo-Target: carrier` plus `X-Alotempo-Route-Set: <id ≥ 100>`.

Call control now needs routing data (which tenant owns a dialled number, which queue answers it, who is in the queue, where an agent may dial out) and a way to pick a free agent that stays correct when several call-control instances run at once (rulebook 05: deploys never drop calls, so at least two instances always run). The data must stay tenant-isolated at the database (rulebook 02) even though call control serves every tenant.

## Considered options

For agent state and reservation:

1. Valkey keys per agent with Lua scripts for reservation (ADR-0007's first sketch).
2. PostgreSQL rows per agent, reserved with `SELECT … FOR UPDATE SKIP LOCKED` inside a short transaction.
3. A single call-control leader that holds all agent state in memory.

For tenant isolation of call control's database access:

a. Connect as the application role `alotempo_app`.
b. A dedicated role `alotempo_call_control`, NOBYPASSRLS, with only the grants it needs, binding the tenant per transaction exactly like the web app; two SECURITY DEFINER functions resolve the tenant of a dialled number or of an agent before a tenant is bound.

## Decision outcome

Chosen options: **2** and **b**.

- Agent state lives in `agent_states` (one row per agent: `offline`, `available`, `break`, plus `active_call_id`, `last_call_ended_at`). The agent desktop sets `available` and `break` through the web app; call control reserves the longest-idle available queue member with `FOR UPDATE SKIP LOCKED`, writes `active_call_id`, and clears it when the call ends. Two instances can never reserve the same agent, there is no leader to fail over, and a crashed instance leaves rows that a sweep clears by checking the live call list. Valkey stays a cache option if measured load ever needs it (30 agents, 45 peak calls is far below PostgreSQL's limits for this pattern).
- Routing tables: `call_queues`, `call_queue_members`, `phone_numbers` (E.164, the platform carrier route set that serves it, the queue that answers it, an optional default outbound caller ID), `outbound_dial_prefixes` (per-tenant destination allow-list, rulebook 03 toll-fraud control: an empty list means no outbound calls) and `call_records` (call detail records, retention 2 years per rulebook 04). All are tenant tables with forced RLS; composite foreign keys keep every reference inside one tenant.
- `alotempo_call_control` may read routing data, update only `agent_states` and insert and update only `call_records`. `tenant_routing_for_number(e164)` and `tenant_id_for_agent(user_id)` return identifiers only, and only for active tenants.
- Carrier route sets are platform routing data (Kamailio dispatcher sets, ADR-0041), referenced by id; tenants never see carrier names (owner rule: vendors are not named to customers).
- Outbound calls also need wallet reservation through billing (ADR-0007). Until the billing ledger exists, outbound calling stays off per tenant behind the allow-list: no prefixes, no outbound calls.

### Consequences

- Good: one source of truth for routing and agent state, protected by the same RLS as the rest of the platform; correct concurrent reservation without a coordinator; supervisors and reports read the same rows.
- Good: call control's credentials cannot change users, roles or settings, and cannot read another tenant's rows once a tenant is bound.
- Bad: every reservation is a database round trip (about 1 ms inside the VPC); acceptable against the 2-second setup target.
- Bad: two code bases (Laravel and Go) share the schema; Laravel migrations own it, and the Go service's integration tests run against the migrated schema in CI.

## More information

- ADR-0005 (tenancy), ADR-0007 (call control), ADR-0038 (permissions), ADR-0041 (media plane).
- New permission `routing.manage` (Owner, Admin) guards queues, numbers and the outbound allow-list.
