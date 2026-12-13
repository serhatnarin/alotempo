---
status: accepted
date: 2026-12-13
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0041: Media plane deployment (Kamailio, rtpengine, FreeSWITCH)

## Context and problem statement

ADR-0006 chose Kamailio at the edge, rtpengine for media anchoring and FreeSWITCH for media features; ADR-0007 puts call control and ACD in a Go service. This ADR decides how that stack runs in the environment accounts: hosts, addressing, ports, certificates, images, browser signalling and agent SIP credentials. Constraints: carriers need stable public IP addresses (allow-lists, TLS), browsers need WebRTC (WSS signalling, DTLS-SRTP media) from anywhere, deploys must never drop calls (rulebook 05), everything is reproducible from Git and scanned like the web image.

## Considered options

- Hosts: (a) EC2 instances with Elastic IPs running containers through ECS with host networking; (b) Fargate (no UDP port ranges, no static public IPs per task: rejected); (c) EC2 with packages installed by user data (not reproducible or scannable as an artefact: rejected).
- Architecture: (a) x86-64; (b) arm64 Graviton (about 15 % cheaper). FreeSWITCH must be built from source (its Debian packages need a vendor account token); arm64 builds on this repository's x86 CI runners would run under emulation for hours (ADR-0036 has the same constraint).
- Browser signalling: (a) SIP over WebSocket through the Cloudflare Tunnel to an internal load balancer; (b) WSS directly on the edge nodes' public addresses.
- Carrier TLS certificate: (a) ACM exportable public certificate, DNS-validated in Cloudflare by Terraform; (b) Let's Encrypt through DNS-01 (needs another DNS-capable API token on the hosts).

## Decision outcome

- **Two node roles per environment, one node per Availability Zone each** (the high-availability floor in `docs/architecture/sizing-assumptions.md`):
  - **Edge nodes** in the public subnets, each with an Elastic IP: Kamailio (SIP over TLS 5061 from carriers, SIP over WebSocket from the tunnel) and rtpengine (RTP/SRTP UDP 20000-29999, DTLS-SRTP and ICE towards browsers). Combining them halves public addresses and instances without losing a failure domain.
  - **Media nodes** in the private app subnets: FreeSWITCH (IVR, queue media, recording, supervisor listen/whisper/barge, conferencing), reachable only from the edge nodes and the call-control service; Event Socket bound to the private address with a secret from Secrets Manager.
- **x86-64** (c7i family) for all media nodes, so every image is built natively in CI. Revisit Graviton when arm64 runners are available to this repository; the cost difference is recorded in the cost estimate.
- **Containers on EC2 through ECS** with host networking on Bottlerocket (minimal, read-only root, SELinux, signed updates), a fixed Bottlerocket version pinned in Terraform and updated by reviewed commits. Images (`alotempo/kamailio`, `alotempo/rtpengine`, `alotempo/freeswitch`) are built in CI from pinned upstream sources, scanned, carry SBOM and provenance, are tagged by Git tree hash and promoted staging to production like the web image (ADR-0024, ADR-0036). Instances are fixed Terraform resources (stable Elastic IPs for carrier allow-lists), replaced one AZ at a time.
- **Zero-drop deploys**: each node drains before replacement: Kamailio stops taking new dialogs on that node (dispatcher state and DNS weight), FreeSWITCH pauses new calls and waits for active calls to end (bounded), then the task restarts. Carriers and browsers are given both edge nodes for failover.
- **Browser signalling (option a)**: `sip.<host>` WebSocket through the existing Cloudflare Tunnel (ADR-0025) to an internal Network Load Balancer in front of both edge nodes. Zero inbound signalling ports for browsers, Cloudflare DDoS protection, and the client address arrives in `CF-Connecting-IP` for rate limits and fraud rules. Media still flows browser to rtpengine directly (or through TURN, ADR-0008).
- **Carrier signalling**: SIP over TLS on 5061 to `edge-<az>.sip.alotempo.com` (DNS-only records, never proxied), security groups open 5061 only to each carrier's published signalling ranges, kept as data in Terraform. SRTP mandatory with carriers that support it (both current candidates do). No plain UDP 5060 on the internet.
- **Certificate (option a)**: one ACM exportable public certificate per environment for the edge names, DNS-validated in Cloudflare by Terraform; AWS renews it, a small job exports the renewed certificate into Secrets Manager and Kamailio reloads TLS without dropping calls. No extra DNS-capable secret on internet-facing hosts.
- **Agent SIP credentials**: no stored SIP passwords. The web app issues short-lived credentials on sign-in (username = expiry and user id, password = HMAC-SHA256 with a per-environment secret in Secrets Manager); Kamailio verifies them with `auth_ephemeral`. Credentials are bound to the tenant and expire within hours.
- **Logs and metrics** to CloudWatch (retention as decided for application logs), SIP and RTP quality metrics to the observability stack (ADR-0016); no call content or phone numbers in logs (rulebook 04).

### Consequences

- Good: stable addresses for carriers, no inbound signalling port for browsers, the same build, scan and promotion path as every other image, failure domains per AZ, no stored agent SIP passwords.
- Bad: EC2 nodes to patch (Bottlerocket versions) and to drain on every change; x86 costs about 15 % more than Graviton for the four nodes; an internal load balancer for WebSocket signalling; the ACM exportable certificate has a yearly fee per name.

## More information

ADR-0006, ADR-0007, ADR-0008, ADR-0024, ADR-0025, ADR-0036; rulebook 05.
