# Architecture overview

The full Phase 0 architecture plan, with the system diagram, is the living document [Call center platform: architecture plan (Phase 0)](https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT). Decisions taken from it are recorded as ADRs in [../adr/](../adr/README.md); this folder receives Mermaid diagrams and per-area architecture notes as each area is built.

Summary:
- Modular Laravel 13 monolith on ECS Fargate in AWS `eu-central-1`, behind Cloudflare (ADR-0003).
- RDS PostgreSQL 18 with forced Row-Level Security per tenant (ADR-0004, ADR-0005).
- Voice tier: Kamailio + rtpengine + FreeSWITCH on EC2, driven by a Go call-control and ACD service (ADR-0006, ADR-0007).
- WhatsApp Cloud API direct as Meta Tech Provider (ADR-0014); AI on Bedrock EU and ElevenLabs EU behind a provider abstraction (ADR-0015).
- Double-entry billing ledger with one-way Zoho Books sync (ADR-0012, ADR-0013).
