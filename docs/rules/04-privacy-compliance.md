# 04 · Privacy and Compliance

Frameworks: EU GDPR, Turkish KVKK (Law No. 6698, including the 2024 cross-border transfer amendments), ePrivacy where applicable, PCI DSS scope minimisation. This is engineering guidance, not legal advice; legal documents are reviewed by counsel.

## Roles
- Platform = Data Processor; tenant = Data Controller. A Data Processing Agreement (GDPR Art. 28) and a KVKK-compliant processing agreement are signed with every tenant.
- Maintain a public sub-processor list (AWS, Cloudflare, carriers, AWS Bedrock, ElevenLabs, Meta/WhatsApp, email provider) with change notification to tenants.
- Records of processing activities and DPIAs for recording, AI analysis and any monitoring-adjacent feature.

## Data minimisation and masking
- Collect only what a feature needs. Phone numbers stored in E.164; displayed masked to roles without need-to-know (for example `+90 5** *** **12`).
- Logs, traces, metrics and error reports contain no raw PII, call content, transcripts, payment data or secrets. Structured logging with a redaction layer and tests for it.
- Payment card data never enters our systems or recordings: hosted payment pages, and pause-and-resume or DTMF masking during card capture.

## Call recording and consent
- Recording is off by default per tenant and enabled by the tenant (controller) with a configured lawful basis.
- Mandatory configurable pre-call announcement per language and per campaign; consent/objection captured as an event linked to the call; recording suppressed when the caller objects where the tenant's policy requires.
- Recordings encrypted with per-tenant keys; playback and download are permissioned and audited; downloads watermarked/expiring links.

## Retention and deletion
- Every data category has a tenant-configurable retention period within platform bounds, enforced by scheduled jobs with audit evidence. Defaults (until tenants configure): recordings 90 days, transcripts and AI summaries 90 days, call detail records 2 years (billing/legal), audit logs 2 years, application and server logs 1 year (ADR-0046; they contain no PII, call content or secrets), backups 35 days.
- Data subject requests (access, erasure, rectification, portability) supported via tenant-admin tools and API within statutory deadlines (GDPR one month; KVKK 30 days).
- Tenant off-boarding: full export in open formats, then verified deletion including crypto-shredding of tenant keys; deletion certificate issued.

## Cross-border transfers
- Default processing and storage in the EU (Frankfurt). Transfers outside the EU/Turkey (for example AI or voice vendors) only with SCCs/KVKK standard contracts, transfer impact assessment, and tenant opt-in where required.
- Agents working "anywhere in the world" access data remotely; no tenant data is stored on the agent's device beyond the browser session.

## Employment and agent privacy
- No screen, webcam or keystroke capture (see 00). Agent location/IP is used for security and fraud only, disclosed in the agent privacy notice.
