#!/usr/bin/env bash
# Local gate for the call-control service (rulebook 01): formatting, vet
# and unit tests with the race detector. CI runs the same checks, plus
# static analysis, the vulnerability check and the database suite, in the
# pinned image (job call-control).
set -euo pipefail
cd "$(dirname "$0")/../call-control"
unformatted=$(gofmt -l .)
if [ -n "$unformatted" ]; then
	echo "Not gofmt-formatted:" >&2
	echo "$unformatted" >&2
	exit 1
fi
go vet ./...
go vet -tags integration ./...
go test -race -count=1 ./...
