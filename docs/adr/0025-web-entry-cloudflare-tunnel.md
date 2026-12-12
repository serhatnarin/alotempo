---
status: accepted
date: 2026-12-12
deciders: Claude (engineering authority delegated by the owner, Serhat Narin, 2026-12-12); owner approved the token permission the same day
---

# ADR-0025: Web entry through Cloudflare Tunnel, no public load balancer

## Context and problem statement

The web app and API are served to browsers and tenants through Cloudflare (ADR-0003, ADR-0019). A public Application Load Balancer would have to be locked to Cloudflare's address ranges, needs its own certificate and WAF, and its access logs support only S3-managed encryption, which conflicts with rulebook 03 (KMS at rest for object storage). The rulebook forbids suppressing that finding.

## Considered options
1. Public ALB restricted to Cloudflare IP ranges, ACM certificate, AWS WAF, access logs with SSE-S3.
2. Cloudflare Tunnel: `cloudflared` tasks in private subnets dial out to Cloudflare and forward to the web service over ECS Service Connect.

## Decision outcome

Option 2. Each environment has one remotely managed tunnel (`alotempo-staging`, `alotempo-production`) whose ingress rules and proxied DNS record (`staging.alotempo.com`, `app.alotempo.com`) are in Terraform. The application has no public IP, load balancer or inbound port. Cloudflare terminates TLS with its edge certificate, and WAF, rate limiting and Cloudflare for SaaS custom hostnames (ADR-0019) apply at the edge.

Credentials:
- CI uses the account-owned token `alotempo-ci` (zone alotempo.com: DNS, SSL and certificates, zone settings; Omnipulse account: Cloudflare Tunnel), read from Secrets Manager in the management account and masked; it never enters Terraform state.
- Cloudflare generates each tunnel's secret. After every apply CI copies the tunnel token from the Cloudflare API into the SSM SecureString parameter `/alotempo/<env>/cloudflared/tunnel-token` (per-environment KMS key), so it is never in state, code or logs. `cloudflared` tasks receive it as an ECS secret.
- Token rotation (rolling the tunnel secret, then redeploying `cloudflared`) ships with the `cloudflared` service as a scheduled CI job.

Media (SIP, RTP, WebRTC TURN) does not pass through Cloudflare; it reaches the media servers directly (ADR-0006, ADR-0008).

### Consequences
- Good: zero inbound attack surface for the app; no ALB, ACM or AWS WAF cost (about 25 USD/month saved per environment); edge security in one place.
- Bad: Cloudflare is the only web entry (already true by design); at least two `cloudflared` tasks across AZs are required for availability.
