---
status: proposed
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0016: Observability backend

## Context and problem statement

OpenTelemetry traces, metrics and logs with call-ID correlation, plus SIP capture.

## Considered options

1. Amazon Managed Prometheus + Managed Grafana + CloudWatch Logs
2. Grafana Cloud (EU)
3. Self-hosted LGTM stack

## Decision outcome

Chosen option: to be decided in Milestone 0 on cost and data-residency comparison; Homer (HEP) for SIP capture in all options.

### Consequences

- Instrumentation is vendor-neutral (OpenTelemetry), so the backend can change later.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
