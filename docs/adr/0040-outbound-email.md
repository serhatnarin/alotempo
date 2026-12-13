---
status: accepted
date: 2026-12-13
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0040: Outbound platform e-mail through Amazon SES

## Context and problem statement

Invitations (ADR-0039) and password resets need reliable, authenticated e-mail in Turkish and English. The apex `alotempo.com` publishes a null MX, `SPF -all` and `DMARC p=reject` because it sends nothing; that stays. Tenant-branded sending domains (ADR-0019) come later.

## Considered options

1. Amazon SES in each environment account.
2. A third-party e-mail API (for example Resend, Postmark).
3. SMTP through a mailbox provider.

## Decision outcome

Option 1: SES is already inside the AWS data processing agreement and the EU region, needs no extra vendor, and works with the task's IAM role (no API key to store or rotate).

- **Sending subdomain per environment**: `notify.alotempo.com` (production) and `notify.staging.alotempo.com` (staging), sender `no-reply@` that domain. Easy DKIM with 2048-bit keys, custom MAIL FROM `bounce.<domain>` (SPF aligned), the subdomain's own `DMARC p=reject; adkim=s`, and a null MX because nothing is received there. All DNS records are Terraform-managed in Cloudflare and never proxied.
- **Configuration set** on every message: TLS required to the receiving server, reputation metrics, automatic suppression of bounced and complaining addresses.
- **Least privilege**: the web task role may call `ses:SendEmail` only on that identity and configuration set, and only with `no-reply@<domain>` as sender.
- **Laravel** uses the `ses-v2` mailer with the configuration set; no keys in configuration.
- **Production access**: new SES accounts start in the sandbox (only verified recipients, 200 messages a day). Leaving it is a request to AWS that the owner approves; until then, password reset stays off in deployed environments (`FEATURE_PASSWORD_RESET=0`).
- **Later**: bounce and complaint events to the observability stack with alerts; tenant sending domains (ADR-0019).

### Consequences

- Good: authenticated mail (SPF, DKIM, DMARC aligned) from the first message, no stored credentials, no new sub-processor.
- Bad: SES sandbox limits until AWS grants production access; per-environment identities to maintain (all in Terraform).
