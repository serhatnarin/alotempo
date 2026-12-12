# Sizing assumptions

Status: **assumption, not owner-confirmed** (2026-12-12). Omnipulse's agent count and peak concurrency were not provided; these values size Milestone 0 and 1 infrastructure and load tests. Replace them with measured figures from the pilot.

| Parameter | Assumed value | Why |
| --- | --- | --- |
| Omnipulse agents at go-live | 50 named, 40 concurrent | Typical mid-size Turkish outsourced call centre |
| Omnipulse peak simultaneous calls | 60 (agents plus IVR and queue legs) | 1.5 × concurrent agents |
| Platform design target (Gate 3) | 500 concurrent agents per tenant, 2,000 platform-wide | Enterprise-scale exit criterion |
| Media node capacity (to be load-tested) | 200 to 400 transcoded calls per 8-vCPU FreeSWITCH node | Engineering estimate |
| Initial media pool | 2 FreeSWITCH, 2 Kamailio, 2 rtpengine nodes across 2 AZs | N+1 at assumed peak |
| Recording storage | 90-day retention, about 0.5 MB per call-minute (Opus, mono) | Rulebook default retention |
