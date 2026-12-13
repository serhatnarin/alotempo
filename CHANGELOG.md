# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Fixed
- Permission gates now grant nothing to a user outside their own tenant, even when a user object and its cached permissions outlive the request that loaded them (defence in depth behind tenant-scoped sign-in).
- The tenant is now bound before a signed-in user is restored from the session, before route models are resolved and before permission checks (middleware priority anchor).

### Added
- Expiring SIP credentials for the agent desktop (`POST /telephony/sip-credentials`, ADR-0041): agents with the calls permission get an HMAC-signed credential valid for one shift and bound to their own SIP identity; issuance is audited, responses are never cached, and browser calling reports itself unavailable instead of running with a weak or missing secret. A shared test vector keeps the web app and the edge nodes in agreement.
- Media node image (`media/freeswitch`, ADR-0041): FreeSWITCH 1.11.5 with sofia-sip and spandsp from verified release commits, minimal module set, every call handed to call control over the event socket, edge-only SIP and call-control-only event socket ACLs, log redaction of phone numbers and SIP users, drain command and health check; media node tests in CI job `media-edge`.
- Media relay image (`media/rtpengine`, ADR-0041): rtpengine mr26.3.1.6 from the verified release commit, userspace forwarding, WebRTC (ICE, DTLS-SRTP, rtcp-mux) towards browsers and policy-limited SDES-SRTP towards carriers, plain RTP to the media pool; end-to-end edge tests with two Kamailio nodes (calls in both directions, calls through the peer node, topology hiding, in-dialog requests, carrier SRTP policy).
- SIP edge image (`media/kamailio`, ADR-0041): Kamailio 6.1.6 from the verified release commit; carrier SIP over TLS from allow-listed ranges with gateway failover and SRTP per carrier, browser SIP over WebSocket with expiring HMAC agent credentials (two keys for rotation), registration replication between edge nodes, rtpengine anchoring (WebRTC towards browsers, plain RTP to the media pool), topology hiding, drain command, health and Prometheus metrics; behaviour tests in CI job `media-edge`.
- ADR-0041: media plane deployment: edge nodes (Kamailio + rtpengine) with Elastic IPs and media nodes (FreeSWITCH) per AZ on Bottlerocket ECS hosts, browser SIP over WebSocket through the Cloudflare Tunnel, carrier SIP over TLS from allow-listed ranges, exportable ACM certificate, ephemeral agent SIP credentials.
- Outbound platform e-mail (ADR-0040): Amazon SES per environment with DKIM, aligned MAIL FROM, DMARC reject and required TLS on `notify.alotempo.com` and `notify.staging.alotempo.com`; Laravel `ses-v2` mailer with the platform configuration set.
- People page and e-mail invitations (ADR-0039): invite by name, address, language and roles; hashed one-time links valid 7 days on the tenant's own host; acceptance leads to mandatory two-factor setup; role editing with owner safeguards; `tenant:invite-owner` for a tenant's first owner; Turkish and English invitation e-mail.
- Tenant roles and permissions (ADR-0038): Owner, Admin, Supervisor, QA, Agent, Billing and Read-only as permission sets, gates per permission, audited role changes with last-owner protection, assignments that cannot reference another tenant's user; Turkish strings for server messages are now checked by the parity test.
- Tenant audit log (ADR-0037): append-only for every database role, per-tenant SHA-256 hash chain computed by PostgreSQL, `audit:verify` command, sign-in and two-factor events recorded, server-generated request ids on every response.
- Sign-in for tenant users (ADR-0035): Fortify with mandatory two-factor authentication and recovery codes, enumeration-safe password reset, Argon2id hashing, Turkish and English screens (Inertia + React + TypeScript), per-tenant rate limits, translation parity test.
- À-la-carte cost calculator: visitors add and remove agent teams, countries, AI voice agent campaigns and WhatsApp messages by country and type; the order is remembered in the visitor's browser; approximate-estimate disclaimer. The public build now fails if any infrastructure supplier name or supplier price source would be published.
- Web application foundation (`web/`, Laravel 13 on PHP 8.5, ADR-0034): tenants and hostnames, users, database-enforced tenant isolation (forced row-level security, application role without BYPASSRLS), tenant resolution by hostname, `tenant:provision` command, isolation test suite, CI job `web` (Pint, Larastan level 8, PHPUnit on PostgreSQL 18).
- Public website foundation (`site/`, ADR-0033) with an interactive TR/EN cost calculator: agent call minutes by destination, phone numbers, AI voice agent calls, WhatsApp templates, call recording and platform costs; customer prices derived at build time from dated vendor list prices; separate internal cost-and-margin build; CI job `site`.
- ADR-0031 (accepted 2026-12-12; contract pending price approval): AI voice agents. ElevenLabs Agents in the EU with zero retention as the voice layer, alotempo as the agent brain (tenant rules, per-tenant knowledge in pgvector with RLS, Bedrock EU), self-assembled pipeline as fallback.
- Platform brand bundle (`brand/`) and ADR-0029: hand-built vector logo with small optical sizes, lockups, mono and reversed versions, favicons and web manifest, app-store and Android adaptive icons, social and e-mail images, CMYK print masters, animated SVG and Lottie with video renders, Plus Jakarta Sans as the brand typeface, and a reproducible generator.
- Content-inspiration review of the largest CX outsourcers' websites (`docs/marketing/research/`).
- Marketing notes (`docs/marketing/`): structure, status model, imagery rules, and first notes harvested from ADR-0001 to ADR-0027 and the rulebook.
- ADR-0028 and rulebook 1.1: marketing notes habit; publishable content is captured in `docs/marketing/` during development.
- Account baseline stack and ADR-0021: per-account keyless deploy role, permissions boundary, secure account defaults.
- Cost estimate for staging and production (`docs/architecture/cost-estimate.md`).
- Mandatory pre-commit, commit-msg and pre-push hooks (`scripts/setup.sh`): secret scanning, Conventional Commits, Terraform fmt/validate/tflint, cfn-lint, actionlint, Checkov.
- CI on every push: all hooks, full-history secret scan, Terraform plan for the organization stack via keyless OIDC.
- Terraform organization stack: alotempo OUs, four member accounts, guardrail SCP (EU regions only, no root user, no IAM users/keys, protected security baseline, encrypted volumes).
- Engineering vault (`docs/`): rulebook, Phase 0 documents, ADR-0001 to ADR-0018, sizing assumptions.
- ADR-0019: tenant white-label branding (brand kit, custom hostnames, tenant e-mail domains).
- ADR-0020 and AWS bootstrap template (`infra/bootstrap/`) with runbook: keyless GitHub OIDC access, encrypted Terraform state.
