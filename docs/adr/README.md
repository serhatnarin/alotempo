# Architecture Decision Records

Format: MADR. Accepted ADRs are immutable; a change is a new ADR that supersedes the old one.

| ADR | Title | Status |
| --- | --- | --- |
| [0001](0001-repository-and-documentation-layout.md) | Repository and documentation layout | accepted |
| [0002](0002-cloud-accounts-and-ownership.md) | Cloud accounts and ownership | accepted |
| [0003](0003-application-hosting.md) | Application hosting | accepted |
| [0004](0004-database-engine-and-version.md) | Database engine and version | accepted |
| [0005](0005-tenancy-model.md) | Tenancy model | accepted |
| [0006](0006-media-and-sip-stack.md) | Media and SIP stack | accepted |
| [0007](0007-call-control-and-acd-service.md) | Call control and ACD service | accepted |
| [0008](0008-turn-provider.md) | TURN provider | proposed |
| [0009](0009-front-end-stack.md) | Front-end stack | accepted |
| [0010](0010-real-time-updates.md) | Real-time updates | accepted |
| [0011](0011-queues.md) | Queues | accepted |
| [0012](0012-billing-ledger.md) | Billing ledger | accepted |
| [0013](0013-zoho-books-integration.md) | Zoho Books integration | accepted |
| [0014](0014-whatsapp-integration.md) | WhatsApp integration | accepted |
| [0015](0015-ai-provider-abstraction.md) | AI provider abstraction | accepted |
| [0016](0016-observability-backend.md) | Observability backend | proposed |
| [0017](0017-mobile-stack.md) | Mobile stack | accepted |
| [0018](0018-identity.md) | Identity | accepted |
| [0019](0019-tenant-white-label-branding.md) | Tenant white-label branding | accepted |
| [0020](0020-ci-access-to-aws.md) | CI access to AWS and the production approval gate | accepted |
| [0021](0021-workload-account-baseline.md) | Workload account baseline, deploy roles and permissions boundary | accepted |
| [0022](0022-data-tier.md) | Data tier: Multi-AZ everywhere, IAM authentication for Valkey | accepted |
| [0023](0023-production-approval-gate.md) | Production approval gate in AWS | accepted |
| [0024](0024-image-registry-and-promotion.md) | Container image registry and staging-to-production promotion | accepted |
| [0025](0025-web-entry-cloudflare-tunnel.md) | Web entry through Cloudflare Tunnel, no public load balancer | accepted |
| [0026](0026-security-services.md) | Organization security services administered from the security account | accepted |
| [0027](0027-human-access-identity-center.md) | Human access to AWS through IAM Identity Center | accepted |
| [0028](0028-marketing-notes-habit.md) | Capture publishable marketing notes during development | accepted |
| [0029](0029-platform-brand-identity.md) | Platform brand identity: logo, typeface and brand bundle | accepted |
| [0030](0030-production-release-pipeline.md) | Production release pipeline with owner approval | accepted |
| [0031](0031-ai-voice-agents-platform.md) | AI voice agents platform and tenant-authored agents | accepted |
| [0032](0032-initial-carrier-twilio.md) | Twilio Elastic SIP Trunking as the initial carrier | accepted |
| [0033](0033-public-website-and-cost-calculator.md) | Public website stack and the customer cost calculator | accepted |
| [0034](0034-web-application-foundation.md) | Web application foundation and tenant isolation wiring | accepted |
| [0035](0035-tenant-user-sign-in.md) | Tenant user sign-in, mandatory two-factor authentication and the web front end | accepted |
| [0036](0036-web-runtime-and-deployment.md) | Web runtime image, password-free database access and deployment | accepted |
| [0037](0037-audit-log.md) | Append-only, tamper-evident tenant audit log | accepted |
| [0038](0038-roles-and-permissions.md) | Tenant roles and permission-based authorisation | accepted |
| [0039](0039-user-invitations.md) | People management and e-mail invitations | accepted |
| [0040](0040-outbound-email.md) | Outbound platform e-mail through Amazon SES | accepted |
| [0041](0041-media-plane-deployment.md) | Media plane deployment (Kamailio, rtpengine, FreeSWITCH) | accepted |
| [0042](0042-call-routing-data-and-agent-reservation.md) | Call routing data and agent reservation | accepted |
| [0043](0043-call-control-instance-leases.md) | Call-control instance leases | accepted |
| [0044](0044-call-wrap-up-notes.md) | Call wrap-up notes | accepted |
| [0045](0045-public-website-hosting.md) | Hosting and releasing the public alotempo.com website | accepted |
| [0046](0046-server-log-retention.md) | Keep server logs for one year | accepted |
| [0047](0047-operations-tasks.md) | Run administrative commands as audited one-off tasks | accepted |
| [0048](0048-platform-administration-console.md) | Platform administration console signed in through IAM Identity Center | accepted |
| [0049](0049-database-master-sign-in.md) | The database master user signs in with IAM tokens after the first bootstrap | accepted |
| [0050](0050-tenant-addresses-domains-and-email.md) | Tenant web addresses, own domains, and domain and e-mail resale | accepted |
| [0051](0051-project-hibernation.md) | Hibernate the platform while the project is on hold | proposed |
