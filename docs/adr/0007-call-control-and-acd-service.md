---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0007: Call control and ACD service

## Context and problem statement

Routing and queueing need long-lived, low-latency, stateful connections to FreeSWITCH. PHP request workers are not suited to this.

## Considered options

1. Laravel workers holding Event Socket connections
2. FreeSWITCH mod_callcenter with Laravel configuration
3. Dedicated Go service for call control and ACD; Laravel owns configuration, data, UI and billing

## Decision outcome

Chosen option: option 3. The Go service consumes configuration from PostgreSQL (tenant-scoped, read-only role), keeps real-time state in Redis, drives FreeSWITCH over the Event Socket, reserves wallet credit through the Laravel billing API, and emits events to the outbox.

### Consequences

- Good: correct tool for real-time control; independent scaling and deploys.
- Bad: a second language in the repository; held to the same CI, test and observability rules.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
