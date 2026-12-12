# alotempo

Multi-tenant cloud contact-centre platform: blended inbound and outbound voice, WhatsApp messaging and calling, and opt-in conversational AI, for agents working from anywhere. Built, owned and operated by **SellTickets Ltd** (UAE). First tenant: Omnipulse Ltd.

Status: **Phase 0 complete, Milestone 0 (Foundations) starting.** No application code yet.

- Start here: [docs/Home.md](docs/Home.md)
- Rules every contributor follows: [docs/rules/README.md](docs/rules/README.md)
- Decisions: [docs/adr/README.md](docs/adr/README.md)

Copyright © 2026 SellTickets Ltd. All rights reserved. Proprietary and confidential.

## Developer setup
1. Clone outside Google Drive (rulebook 01).
2. Install `pre-commit`, `terraform` 1.17.x, `tflint` and `gitleaks`.
3. Run `scripts/setup.sh` once. Hooks are mandatory; never use `--no-verify`.
