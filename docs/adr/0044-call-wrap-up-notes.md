---
status: accepted
date: 2026-12-13
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0044: Call wrap-up notes

## Context and problem statement

After a call the agent needs to write down what was agreed, and supervisors and quality reviewers need to read it next to the call. Notes are call content: they can hold personal data, so storage, access and logging must follow rulebooks 03 and 04. The owner also wants call notes to reach the tenant's CRM; that integration is separate and reads the same notes.

## Considered options

1. Free-text column on `call_records`.
2. A separate tenant table, one note per call, written by the web application.
3. Notes kept only in the tenant's CRM.

## Decision outcome

Chosen option: **2**.

- `call_notes` (forced row-level security, same-tenant composite keys) holds one note per call record and its author. `call_records` stays read-only for the web application; call control never sees notes.
- Only the agent who handled the call writes or edits its note, until 24 hours after the call ended. Up to 4,000 characters.
- Readers: the author, people with `calls.monitor` and people with `quality.review`. Reporting roles see whether a call has a note, not its text.
- The body is encrypted by the application (Laravel encrypter: AES-256-CBC with an HMAC-SHA256 MAC, keyed by APP_KEY) before it reaches PostgreSQL, and never appears in logs or audit context. Audit events record that a note was written or changed, never its text.
- Notes are deleted with their call record (cascade), so retention follows the call detail record. Per-tenant keys for crypto-shredding come with the recordings ADR and will cover notes too.

### Consequences

- Good: notes are usable on day one without depending on a CRM; access matches the roles that already see calls.
- Good: a database dump alone does not reveal note text.
- Bad: notes are not searchable in the database while encrypted; search, when needed, gets its own design.
- Option 1 was rejected because call control writes `call_records` and the web application must not; option 3 because not every tenant has a CRM and the platform must keep its own call history.
