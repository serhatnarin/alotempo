# 08 · Testing and Verification

- Test pyramid: unit (Pest/PHPUnit), feature/integration (real PostgreSQL with RLS enabled, never SQLite), contract tests against the OpenAPI spec, end-to-end (Playwright) for critical agent and admin journeys.
- **Mandatory suites that block merge:**
  - Tenant isolation: for every model/endpoint/job/export/file URL, cross-tenant access attempts fail. A generic test harness checks every new route automatically.
  - Billing and wallet: ledger correctness, idempotent charges, concurrency (no double spend), rounding, rating of CDRs, reconciliation.
  - Masking and redaction: phone numbers and PII masked per role; logs contain no PII.
  - Webhooks: signing, retries, backoff, idempotency, dead-letter, replay.
  - AuthZ: every permission in the RBAC matrix has positive and negative tests.
  - Migrations: up and down run clean in CI.
- Telephony: automated SIP/WebRTC call tests (SIPp or similar) in staging, including TURN-only paths and packet-loss simulation; quality metrics asserted.
- Performance/load tests before each major release against SLO targets (09); chaos tests for media-server and carrier failover.
- Coverage gates: ≥ 80% line coverage overall, ≥ 95% for billing, tenancy, auth and masking modules; mutation testing (Infection) on billing and tenancy. Coverage must not decrease in a PR.
- Flaky tests are fixed or quarantined with an owner and a 7-day deadline, never deleted or skipped silently.
- Bug fixes include a regression test that fails before the fix.
