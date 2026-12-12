# 90 · Open Items (decisions needed from the owner)

| # | Question | Why it matters | Default until decided |
|---|---|---|---|
| 1 | ~~Git workflow~~ **Decided 2026-12-12: direct push to `main`**, with mandatory local hooks and CI-gated deploys (01). | | |
| 2 | ~~Owning company~~ **Decided 2026-12-12: SellTickets Ltd (UAE) builds, owns and publishes the product.** Omnipulse Ltd is the first tenant, invoiced by SellTickets (Zoho Books). | Contracts, DPA party, GitHub org, AWS/Cloudflare accounts, trademark owner all sit with SellTickets. | Repo under a SellTickets GitHub org (owner to confirm) |
| 3 | Relationship to the existing Omnipulse CRM on Cloudflare Workers/D1. Is it integrated, replaced, or unrelated? Should this product also run on Cloudflare instead of Laravel/AWS? | Two stacks double cost and expertise; integration needs an API contract. | Laravel/AWS as in the draft rules; CRM treated as an external system. |
| 4 | Code repo location: clone outside Google Drive, engineering vault in repo `docs/`, business vault in Drive (proposed in phase0/02-vault-and-repo-structure.md, awaiting owner acceptance). | Drive sync corrupts Git repositories. | As in 01. |
| 5 | App server provisioning: Laravel Forge vs. fully IaC (ECS/EKS or Terraform-managed EC2). | Affects reproducibility, auditability and scaling of media servers. | Forge for PHP app servers, Terraform for everything else. |
| 6 | Media stack choice (FreeSWITCH vs. Asterisk vs. other) and carrier shortlist. | Core cost and quality driver. | ADR during discovery. |
| 7 | Target markets and launch countries. | Telecom licensing, emergency calling, number availability, recording-consent law. | Turkey + EU first. |
| 8 | Default retention periods in 04. | Legal/commercial input needed. | Values in 04. |
| 9 | ~~Product name and domain~~ **Decided 2026-12-12: alotempo.com**, bought by the owner (registrant SellTickets Ltd, Cloudflare Registrar, auto-renew, locked, DNSSEC on). Owner accepted the EU trademark risk from ALTEMPO (IR 1866453, classes 9/42); see phase0/01-domain-shortlist.md. | | |
| 10 | Which Cloudflare and AWS accounts host the product. Domain zone currently sits in the owner's Cloudflare account named "Omnipulse". | Separation from Omnipulse (a tenant) and other businesses. | Recommend a SellTickets Cloudflare account and AWS Organization before production. |
| 11 | Commercial model: plans, seat/minute/WhatsApp/AI allowances, wallet top-ups, currency and VAT treatment of SellTickets invoices. | Drives billing ledger and Zoho Books sync design. | Design ledger for all; owner and accountant to set prices and tax treatment. |
| 12 | ~~Delivery model~~ **Decided 2026-12-12:** Omnipulse needs go-live ASAP (already operating); Claude builds with owner review and makes engineering decisions itself, escalating only business choices. | | |
