---
status: accepted
date: 2026-12-12
deciders: Claude (engineering decisions delegated by the owner on 2026-12-12); owner reviews
---

# ADR-0017: Mobile stack

## Context and problem statement

Agents and supervisors on iOS and Android with reliable incoming calls; after the web desktop is proven.

## Considered options

1. Native Swift and Kotlin
2. React Native with native call modules (CallKit, PushKit, ConnectionService, react-native-webrtc)
3. Progressive web app

## Decision outcome

Chosen option: option 2; native apps are the fallback if call-reliability tests fail. A PWA cannot receive VoIP calls reliably on iOS.

### Consequences

- Good: shared TypeScript with the web app.
- Bad: native modules need platform expertise; covered by device test matrix.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
