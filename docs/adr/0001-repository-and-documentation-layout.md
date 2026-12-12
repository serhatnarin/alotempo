---
status: accepted
date: 2026-12-12
deciders: Serhat Narin (owner, SellTickets Ltd)
---

# ADR-0001: Repository and documentation layout

## Context and problem statement

Code and engineering documentation need one versioned source of truth. The original draft put the Git repository inside the Google Drive vault, but Drive sync corrupts `.git/` objects and lock files.

## Considered options

1. Git repository inside the Google Drive vault
2. Engineering vault in the repository's `docs/`, business vault in Google Drive, linked by URL
3. Separate documentation repository

## Decision outcome

Chosen option: option 2. One private monorepo `alotempo` (code, infrastructure, prompts, `docs/` Obsidian vault); local clone outside Google Drive (`~/Developer/alotempo`); business material in Drive `01-Projects/Callcenter`. Layout as in [docs/phase0/vault-and-repo-structure.md](../phase0/vault-and-repo-structure.md).

### Consequences

- Good: history, review and CI for documents; no sync corruption.
- Good: one pipeline proves code, API contract and infrastructure together.
- Bad: business users edit engineering docs through Git or Obsidian with Git, not Drive.

## More information

Architecture plan (Phase 0): https://claude.ai/artifact/4U8ZkRGbQgQraTAZXVQHdT
