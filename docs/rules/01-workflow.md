# 01 · Workflow: Vault, Git, ADRs

## Where things live
- **Code + engineering docs (source of truth): Git.** Private GitHub repository under `serhatnarin` (or the company org once ownership is decided, see 90). The repo contains `docs/` organised as an Obsidian vault: `docs/adr/`, `docs/specs/`, `docs/architecture/`, `docs/runbooks/`, `docs/api/`, `docs/rules/` (a copy of this rulebook).
- **Local clone lives OUTSIDE Google Drive** (for example `~/Code/omnipulse-callcenter`). A Git repo inside a Drive-synced folder gets corrupted by sync conflicts on `.git/` and lock files; this is not acceptable for an enterprise repo.
- **Google Drive "Callcenter" folder (Obsidian vault for business material):** product strategy, commercial notes, meeting notes, vendor quotes, contracts, exported PDFs of specs. It links to repo docs by URL rather than duplicating them.
- Artifacts are encouraged for architecture diagrams, ERDs, API specs, milestone plans and decision memos. Anything that becomes a decision is also committed to `docs/` (diagrams as Mermaid or exported SVG with source).

## Git and GitHub
- **Commit and push every change immediately.** Never leave uncommitted or unpushed work. One logical change per commit.
- **Conventional Commits:** `type(scope): subject` (types: feat, fix, refactor, perf, test, docs, build, ci, chore, security). Subject ≤ 72 characters, imperative. Body explains what changed and why, plus risk and rollback notes. Reference the issue ID.
- **Branching (owner decision 2026-12-12): push directly to `main`.** No feature branches or PRs by default. Because there is no merge gate, quality gates move to before the push and to deploy:
  - Mandatory local pre-commit and pre-push hooks (committed in the repo, installed by the setup script) run formatting, static analysis, secret scanning and the fast test suite; a push is never made with a failing hook, and hooks are never bypassed (`--no-verify` is forbidden).
  - CI runs the full pipeline on every push to `main`. A red `main` is a stop-the-line event: the next commit fixes it (fix forward or `git revert`) before any other work.
  - Production deploys only from a commit whose full CI run is green (see 09).
- `main` is always deployable. Releases are tagged with SemVer (`vMAJOR.MINOR.PATCH`) and a generated CHANGELOG.
- Signed commits (SSH or GPG signing). Linear history. No force-push to `main`. No secrets in history; if one leaks, rotate first, then purge.
- Commit bodies for risky changes (migrations, billing, security, telephony) include: security/privacy impact, tenant impact, rollback plan, test evidence.
- CODEOWNERS for `security/`, `billing/`, `telephony/`, `migrations/`.
- Dependabot (or Renovate) enabled; security updates merged within the SLA in 03.

## Architecture Decision Records
- Any decision that is costly to reverse (technology, vendor, data model, security model, protocol, hosting, pricing logic) gets an ADR in `docs/adr/NNNN-title.md` using MADR format: context, options considered, decision, consequences, status.
- ADRs are immutable once accepted; changes are made by a new ADR that supersedes the old one.
- The rulebook itself changes only via ADR.

## Marketing notes (ADR-0028)
- During all development, capture anything worth publishing on the public website (features, security and compliance strengths, audio quality, architecture benefits, differentiators) as notes in `docs/marketing/`, in the same commit as the change that earns them or the next one.
- Each note states the claim, why it matters to a call centre, the evidence (ADR, runbook, test, metric) and a status: `live`, `decided` or `target`. Only `live` claims are published as fact.
- English source with a Turkish draft for every headline claim. Never secrets, identifiers, internal hostnames, tenant or personal data, or attacker-useful security detail.
- Competitor sites are studied for structure and themes only, never copied. The public site will be an original, premium design in an Apple-like spirit, with imagery generated through ElevenLabs.

## Work tracking
- Every change maps to an issue with acceptance criteria. Bugs carry severity (S1–S4) and tenant impact.
