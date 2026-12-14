#!/usr/bin/env bash
# Runs `terraform test` (mocked providers, no cloud access) in every module
# that has a tests/ directory, against its committed provider lock file.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
status=0
for tests in infra/terraform/modules/*/tests; do
  module="$(dirname "$tests")"
  echo "terraform test: ${module}"
  terraform -chdir="$module" init -backend=false -input=false -lockfile=readonly > /dev/null
  terraform -chdir="$module" test -no-color || status=1
done
exit "$status"
