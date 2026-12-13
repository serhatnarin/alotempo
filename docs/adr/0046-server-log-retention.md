---
status: accepted
date: 2026-12-13
deciders: Serhat Narin (owner, decision card 2026-12-13 06:46Z); Claude
---

# ADR-0046: Keep server logs for one year

## Context and problem statement

Rulebook 04 set application logs to 30 days. The security scanner (Checkov CKV_AWS_338) requires CloudWatch log groups to keep logs for at least one year, and every other platform log group (network flow logs, database, cache, edge connector, compute) already keeps 365 days or more. Keeping the web application's logs at 30 days would have needed two new scanner exceptions. Longer logs help incident investigation and ISO 27001 / SOC 2 evidence; the privacy cost is low because logs carry no PII, call content or secrets (rulebook 04, redaction tests).

## Considered options

1. Application logs 30 days, with scanner exceptions for the web log groups.
2. All server logs one year.

## Decision outcome

Chosen option: **2**, chosen by the owner.

- Application and server logs are kept for one year (365 days) on every log group; the web-platform module refuses less.
- Rulebook 04 is amended (version 1.2): "application and server logs 1 year".
- The no-PII-in-logs rules and their tests are unchanged and now matter for longer.

### Consequences

- Good: one retention rule for all logs; no scanner exceptions; longer evidence for incidents and audits.
- Bad: a small CloudWatch storage cost increase; any logging mistake that leaks personal data would persist longer, so redaction tests stay mandatory for every service.
- The public privacy documentation and the record of processing state one year for server logs.
