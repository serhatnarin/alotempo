> **Superseded on 2026-12-12 by the rulebook in [rules/README.md](rules/README.md).** Kept as the original draft for history.

# Project Rules & Engineering Standards
*(Claude: You may split these rules into modular memory/vault files as the project grows.)*

## 1. Workspace, Obsidian Vault & GitHub Workflow
- **Vault Location:** Maintain all project documentation, architecture decision records (ADRs), specs, and planning notes in an **Obsidian-style Markdown vault** inside the project's Google Drive folder (synced locally to macOS).
- **Repository:** The Git repository lives inside this vault folder and syncs to a **private GitHub repository** under the `serhatnarin` GitHub account.
- **Mandatory Auto-Commit & Push:** After **every** code change, automatically generate a clear commit **subject** and **summary** describing what changed and why, commit it, and **push directly to `main`**. Never leave uncommitted changes.
- **Planning & Artifacts:** You are free and encouraged to use Artifacts for system architecture diagrams, database schemas, API specs, and milestone plans before writing code.

## 2. Domain & Cloudflare Integration
- Connect to the user's **Cloudflare** account to search for available, short `.com` domain names.
- Domain criteria: Creative, brandable, relevant to cloud call centers/communications, and **easy to read, pronounce, and spell in both Turkish and English**.

## 3. Architecture & Multi-Tenancy Guardrails
- **Strict Tenant Isolation:** Every database table, storage bucket prefix (recordings/docs), vector/RAG index, webhook, SIP trunk config, and WhatsApp credential must be strictly scoped by `tenant_id`. Zero cross-tenant data leakage.
- **Data Processor Boundary:** Architect logging, masking, and retention policies so the platform operates cleanly as a Data Processor for subscriber call centers.
- **Cost-First Telecom Design:** Always prioritize the lowest per-minute and infrastructure cost (self-hosted media server + BYOC SIP + wholesale routing) over expensive turnkey CPaaS voice SDKs.
- **No Screen Recording:** Never design or implement desktop screen capture, webcam monitoring, or keystroke logging.
- **Audio Quality First:** For desktop/Windows agents, prioritize WebRTC stability (Opus, TURN/STUN, echo cancellation, noise suppression) to achieve Google Meet / MS Teams call quality with minimal IT administration.
- **Config-Driven AI Models:** Store AWS Bedrock model IDs and ElevenLabs voice IDs in configuration/database—never hardcode them—so models can be upgraded without code rewrites.

## 4. Stack & Code Quality Conventions
- **Backend:** Laravel 13, PHP 8.4+, PostgreSQL 17 (with `pgvector` for per-tenant AI RAG if appropriate), deployed via Laravel Forge on AWS `eu-central-1` behind Cloudflare.
- **Units & Formatting:** Use the **metric system** exclusively in all documentation and UI.
- **Testing & Verification:** Write automated tests for billing/wallet deductions, tenant isolation, phone number masking, and webhook delivery.
