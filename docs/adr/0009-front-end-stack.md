---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0009: Front-end stack

## Context and problem statement

One UI stack for agent desktop, tenant admin and Platform Console; keyboard-first, accessible, TR+EN; reuse for mobile.

## Considered options

1. Blade + Livewire
2. Inertia 2 + Vue 3 + TypeScript
3. Inertia 2 + React + TypeScript

## Decision outcome

Chosen option: option 3, TypeScript `strict`, shared component library, ICU messages.

### Consequences

- Good: ecosystem for WebRTC/real-time UIs; code sharing with React Native (ADR-0017).
- Bad: heavier client bundle than Livewire; mitigated by code splitting.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
