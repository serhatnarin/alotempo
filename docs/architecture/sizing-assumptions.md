# Sizing assumptions

Status: **partly owner-confirmed** (2026-12-12). The owner confirmed Omnipulse's agent count and working hours; peak concurrency and destination countries are still assumptions. These values size Milestone 0 and 1 infrastructure and load tests. Replace the assumptions with measured figures from the pilot.

| Parameter | Value | Source |
| --- | --- | --- |
| Omnipulse agents at go-live | about 30 | **Owner, 2026-12-12** (replaces the assumed 50 named / 40 concurrent) |
| Agent working time | 6 to 8 hours a day | **Owner, 2026-12-12** |
| Omnipulse concurrent agents | up to 30 (all agents on one shift) | Assumption: worst case until the shift pattern is known |
| Omnipulse peak simultaneous calls | 45 (agents plus IVR and queue legs) | Assumption: 1.5 × concurrent agents |
| Omnipulse call minutes per month | about 200,000 to 280,000 agent-connected minutes | Derived: 30 agents × 6 to 8 h × 22 working days × 70 % occupancy; drives carrier cost, not AWS cost |
| Destination countries | unknown | Open (rulebook 90); drives carrier choice and LCR |
| Platform design target (Gate 3) | 500 concurrent agents per tenant, 2,000 platform-wide | Enterprise-scale exit criterion |
| Media node capacity (to be load-tested) | 200 to 400 transcoded calls per 8-vCPU FreeSWITCH node | Engineering estimate |
| Initial media pool | 2 FreeSWITCH (c7g.large), 2 Kamailio, 2 rtpengine (c7g.medium) across 2 AZs | High-availability floor: one node per AZ per role. At 45 peak calls one c7g.large FreeSWITCH node carries the full load if the other AZ fails, with headroom for recording and transcoding |
| Recording storage | 90-day retention, about 0.5 MB per call-minute (Opus, mono) | Rulebook default retention; recording is off by default |

## What the confirmed numbers change
- AWS infrastructure: almost nothing. Production already runs at its high-availability floor (two of everything across two Availability Zones), which is sized by resilience rather than agent count. Only voice data transfer scales with minutes.
- Carrier cost: the 200,000 to 280,000 monthly minutes are the main variable cost and depend on destination countries and the carrier choice (still open).
