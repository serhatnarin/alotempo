# Operations requests (ADR-0047)

Add one JSON file per command under `<environment>/` (only `staging/` for
now), named `YYYY-MM-DD-short-purpose.json`. Pushing it to `main` runs it
once through the `ops-task` workflow; the file stays as the record. Never
edit or reuse a request that ran: add a new one. Never put personal data
(names of people, e-mail addresses, phone numbers) in a request.

```json
{"command": "tenant:provision", "arguments": {"slug": "acme", "name": "Acme Contact Centre", "host": "acme.staging.alotempo.com", "locale": "en"}}
{"command": "audit:verify", "arguments": {"tenant": "0194a3b2-7c1d-7e00-8000-000000000001"}}
{"command": "platform:staff", "arguments": {"action": "allow", "user": "<IAM Identity Center user id>"}}
```

Allowed commands and argument rules: `infra/ops/request-to-command.py`.
