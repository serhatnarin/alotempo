# Call control

Go service that drives every call on the media plane (ADR-0007, ADR-0041, ADR-0042). FreeSWITCH media nodes hand each call to it over the outbound event socket (`socket $${call_control_address} async full`); call control decides where the call goes and sends it back through an edge node.

## What it does

- **Inbound (carrier to tenant number):** resolves the dialled E.164 number to its tenant and queue, writes a call record, rings the caller back (`ring_ready`) and offers the call to the longest-idle available queue member until one answers, the caller hangs up or the queue's maximum wait passes. Agents who do not answer are skipped for the rest of that round.
- **Outbound (agent browser to destination):** trusts only the agent identity the edge took from the verified SIP credential, checks the destination against the tenant's allow-list (empty list: no outbound calls), uses the tenant's default caller ID and its carrier route set, and allows one call per agent.
- **Agent reservation:** `FOR UPDATE SKIP LOCKED` in PostgreSQL, so any number of instances can run without double-booking an agent.
- **Isolation:** connects as `alotempo_call_control` (no BYPASSRLS, minimal grants); every tenant query runs in a transaction bound to one tenant.
- **Privacy:** logs carry call, tenant, queue and agent ids, never phone numbers or names.
- **Crash safety (ADR-0043):** each instance keeps a lease (heartbeat every 5 s); reservations name their instance; surviving instances release agents held by an instance whose lease is 30 s stale and close those call records as `CALL_CONTROL_LOST`. An instance that loses its lease drains and exits.
- **Deploys never drop calls:** on SIGTERM it stops accepting new calls, reports 503 on `/health` and waits for calls in progress (`DRAIN_TIMEOUT`).

## Configuration

| Variable | Default | Meaning |
|---|---|---|
| `LISTEN_ADDRESS` | (required) | Event socket listener, `ip:port` on the private network |
| `OPS_ADDRESS` | (required) | `/health` and `/metrics` |
| `MEDIA_NODE_CIDRS` | (required) | Networks media nodes connect from; others are closed at once |
| `DATABASE_HOST`, `DATABASE_NAME` | (required) | PostgreSQL |
| `DATABASE_PORT` | `5432` | |
| `DATABASE_USER` | `alotempo_call_control` | |
| `DATABASE_IAM_AUTH` | `true` | IAM token per connection; `false` only for local runs with `DATABASE_PASSWORD` |
| `DATABASE_SSLMODE` | `verify-full` | |
| `DATABASE_SSLROOTCERT` | | RDS CA bundle path |
| `DATABASE_MAX_CONNECTIONS` | `20` | |
| `EDGE_SIP_PORT` | `5060` | Internal SIP port of the edge nodes |
| `QUEUE_POLL_INTERVAL` | `1s` | How often a waiting call looks for a free agent |
| `HANDSHAKE_TIMEOUT` | `5s` | |
| `DRAIN_TIMEOUT` | `2h` | Longest wait for calls in progress on shutdown |

## Tests

- `scripts/call-control-checks.sh` (pre-commit hook): gofmt, vet, unit tests with the race detector (event socket protocol against a scripted FreeSWITCH, routing rules, call flows against fakes, configuration).
- Database suite (`-tags integration`), run by CI job `call-control` as the call-control role against the schema the web migrations create: tenant resolution, isolation, longest-idle order, 20 concurrent reservations over 3 agents, call record lifecycle, refused writes.
- CI also runs staticcheck and govulncheck in the pinned image.

## Next

- Media-plane call-path test through FreeSWITCH to a real call-control process, then deployment next to the media nodes.
