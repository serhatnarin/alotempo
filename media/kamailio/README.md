# SIP edge image (Kamailio)

Kamailio 6.1 built from the upstream release tag (commit verified) on Debian trixie pinned by digest. Runs on the edge nodes next to rtpengine (ADR-0041).

| Listener | Purpose | Reachable from |
| --- | --- | --- |
| TLS 5061 (advertises the Elastic IP) | Carrier SIP | Carrier signalling ranges only (security group and address group 1) |
| TCP 8080 | SIP over WebSocket | Internal load balancer behind the Cloudflare Tunnel; `CF-Connecting-IP` required |
| TCP 5060 | Internal SIP | FreeSWITCH nodes, call control (address group 2), peer edge node (registration replication) |
| TCP 9090 | `/health`, `/metrics` | VPC only |

## Runtime contract

Environment (set by the ECS task definition; secrets from Secrets Manager):

- `PRIVATE_IP`, `PUBLIC_IP`, `DMQ_PEER_IP`, `SIP_DOMAIN`: validated by the entrypoint.
- `SIP_EPHEMERAL_SECRET`, `SIP_EPHEMERAL_SECRET_PREVIOUS`: HMAC keys for agent credentials (two, for rotation without dropping registrations).
- `TOPOLOGY_MASK_KEY`: key for topology hiding towards carriers and browsers.
- `TLS_CERTIFICATE_PEM`, `TLS_PRIVATE_KEY_PEM`: exported ACM certificate for the edge names.
- `DISPATCHER_LIST`: set 1 = FreeSWITCH nodes (sent from the `internal` socket by default); sets 100 and above = carrier gateways with attributes `sockname=carrier` and `srtp=required` where the carrier supports SRTP.
- `ADDRESS_LIST`: group 1 = carrier signalling ranges (tag = carrier id), group 2 = FreeSWITCH nodes and call control, group 3 = the peer edge node.

The root filesystem is read-only; `/run/kamailio` must be a tmpfs owned by uid 10001.

## Agent credentials

The web app issues a username `<unix expiry>:<user id>` and the password `base64(HMAC-SHA256(secret, username))`. Kamailio checks the signature, the expiry and that the registered or calling identity is the credential's user. INVITEs reach FreeSWITCH with `X-Alotempo-Agent` set from the verified credential only.

## Draining

`kamailio-drain [max-seconds]` refuses new calls (503 with `Retry-After`, carriers fail over to the peer edge), turns `/health` red so the load balancer stops new browser connections, and waits until active calls end.

## Tests

`media/tests/run-tests.sh` runs two nodes and rtpengine as an edge node runs them and checks health, metrics, the WebSocket rules, credential acceptance, rotation, expiry, identity binding, draining, calls in both directions between a browser and the media pool (WebRTC on the outside, plain RTP inside, hidden topology, in-dialog requests), calls for an agent registered on the peer node, the carrier SRTP policy, and that no secret reaches the logs. CI job `media-edge`.
