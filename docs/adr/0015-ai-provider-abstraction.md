---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0015: AI provider abstraction

## Context and problem statement

AI is opt-in per tenant, EU-processed, configurable without code changes and gated by evals.

## Considered options

1. Single vendor SDK calls in feature code
2. Interface per capability with provider adapters and model IDs stored as data

## Decision outcome

Chosen option: option 2. Text: Amazon Bedrock through EU cross-region inference profiles. Voice agent: ElevenLabs EU residency with Zero Retention Mode (Enterprise contract). Nova 2 Sonic evaluated (EU only in Stockholm; Turkish support unverified).

### Consequences

- Good: vendor swaps are configuration plus eval runs.
- Bad: lowest-common-denominator risk; adapters may expose provider-specific options behind feature flags.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
