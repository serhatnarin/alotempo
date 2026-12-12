# AWS cost estimate (Milestone 0 baseline)

Date: 2026-12-12 · Prices: AWS public price list, EU (Frankfurt) `eu-central-1`, on-demand, USD, downloaded 2026-12-12 · 730 hours/month.
Sizing input: [sizing-assumptions.md](sizing-assumptions.md). Omnipulse has about 30 agents working 6 to 8 hours a day (owner, 2026-12-12); peak concurrency (up to 30 agents, 45 calls) is still an assumption. Revised 2026-12-12: the 30-agent figure lowered voice data transfer, and the estimate now reflects ADR-0025 (Cloudflare Tunnel connectors instead of a public load balancer) and ADR-0030 (release pipeline).

## Summary

| Environment | USD / month (on-demand) |
|---|---:|
| Production | ~1,145 |
| Staging | ~440 |
| Security baseline, all alotempo accounts (GuardDuty, Security Hub, Config, CloudTrail storage) | ~60 |
| **Total** | **~1,645** |

After usage is stable (about 3 months after go-live), a 1-year Compute Savings Plan plus an RDS reserved instance typically cuts compute and database cost by roughly 25–30%, to about **1,170/month**. That is an owner decision at that time.

For Omnipulse's 30 agents this is about 50 USD per agent per month for production infrastructure. The figure falls as tenants are added, because production runs at its high-availability floor and cost grows much more slowly than agent count.

## Production (2 Availability Zones)

| Item | Sizing | Unit price | USD/month |
|---|---|---|---:|
| ECS Fargate (ARM/Graviton) | web 2×(1 vCPU, 2 GB), queue workers 2×(1, 2), Reverb 2×(0.5, 1), call control 2×(1, 2), scheduler 1×(0.25, 0.5), Cloudflare Tunnel connectors 2×(0.25, 0.5) = 7.75 vCPU, 15.5 GB | 0.03725 /vCPU-h, 0.00409 /GB-h | 257 |
| RDS PostgreSQL | db.m7g.large Multi-AZ + 100 GB gp3 | 0.401 /h; 0.274 /GB-mo | 320 |
| ElastiCache (Valkey) | 2 × cache.t4g.medium (primary + replica) | 0.0576 /h | 84 |
| Media servers (EC2 Graviton) | FreeSWITCH 2×c7g.large, rtpengine 2×c7g.medium, Kamailio 2×c7g.medium, 6×30 GB gp3 | 0.0825 / 0.0412 /h; 0.0952 /GB-mo | 258 |
| Public IPv4 | 6 media + 2 NAT (no load balancer, ADR-0025) | 0.005 /h each | 29 |
| NAT gateways | 2 (one per AZ) + ~50 GB processed | 0.052 /h; 0.052 /GB | 79 |
| Release pipeline (ADR-0030) | CodePipeline V2 action minutes, CodeBuild ARM minutes, release bucket and key | per minute | 5 |
| Data transfer out | ~240 GB (voice ≈ 190 GB at 30 agents) | 0.09 /GB | 22 |
| CloudWatch | ~30 GB logs, ~100 custom metrics, alarms | 0.63 /GB; 0.30 /metric | 55 |
| KMS + Secrets Manager | ~10 keys, ~20 secrets | 1.00 /key; 0.40 /secret | 18 |
| S3 + cross-region backup copies (eu-west-1) | small at start | | 17 |
| | | **Production total** | **~1,145** |

## Staging (2 Availability Zones for data, same architecture, smallest sizes)

| Item | USD/month |
|---|---:|
| Fargate (one task per service, 2 vCPU / 4 GB total, plus 2 tunnel connectors) | 83 |
| RDS db.t4g.medium Multi-AZ + 50 GB (ADR-0022) | 122 |
| ElastiCache 2 × cache.t4g.small (ADR-0022) | 42 |
| Media 3 × c7g.medium + EBS | 99 |
| Public IPv4 (3 media + 1 NAT), 1 NAT gateway | 55 |
| CloudWatch, KMS, Secrets, data transfer | 40 |
| **Staging total** | **~440** |

## Not included (separate bills or later decisions)
- Telephony carrier minutes and phone numbers (pass-through to tenants).
- WhatsApp (Meta) conversation and calling fees; Bedrock and ElevenLabs usage (per tenant, metered).
- Cloudflare plan and Cloudflare for SaaS custom hostnames (ADR-0019); Cloudflare TURN at about 0.05 USD/GB if chosen (ADR-0008).
- Observability backend beyond CloudWatch (ADR-0016, proposed).
- AWS Support plan (Business support recommended before production; owner decision).
- GitHub plan (ADR-0020 production approval gate).

## Spending sequence
1. Now: Organization units, accounts and guardrail policies (no cost).
2. Staging environment (~440/month; ~370 before ADR-0022 made its data tier Multi-AZ) once approved.
3. Production (~1,145/month + security baseline) shortly before Omnipulse go-live.
