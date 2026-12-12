#!/usr/bin/env bash
# One-time developer setup: installs the mandatory Git hooks (rulebook 01).
set -euo pipefail

command -v pre-commit >/dev/null || { echo "Install pre-commit first: https://pre-commit.com/#install" >&2; exit 1; }
for tool in terraform tflint gitleaks; do
  command -v "$tool" >/dev/null || echo "warning: $tool not found; the related hooks will fail until it is installed" >&2
done

pre-commit install --install-hooks
git config commit.gpgsign true
git config pull.rebase true
echo "Hooks installed. Never use --no-verify."
