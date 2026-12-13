#!/usr/bin/env python3
"""Checks that the app image declares every writable scratch path as a VOLUME.

The web and migration tasks run with a read-only root filesystem and write
only to Fargate bind volumes (infra/terraform/modules/workloads/web.tf,
local.scratch_paths). Fargate creates such a volume as root 0755 unless the
image declares the same path with VOLUME, in which case it copies the
directory with its owner, so the non-root app user can write to it. A path
missing from either list breaks start-up in AWS only, so the two lists must
stay equal.
"""
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
DOCKERFILE = ROOT / "web/Dockerfile"
WEB_TF = ROOT / "infra/terraform/modules/workloads/web.tf"


def dockerfile_volumes() -> set[str]:
    runtime = DOCKERFILE.read_text().split(" AS runtime", 1)[1]
    found = re.findall(r"^VOLUME\s+(\[.*\])\s*$", runtime, re.MULTILINE)
    return {path for line in found for path in json.loads(line)}


def scratch_paths() -> set[str]:
    block = re.search(r"scratch_paths\s*=\s*\{(.*?)\n\s*\}", WEB_TF.read_text(), re.DOTALL)
    if block is None:
        sys.exit(f"{WEB_TF}: local.scratch_paths not found")
    return set(re.findall(r'=\s*"([^"]+)"', block.group(1)))


def main() -> int:
    volumes, paths = dockerfile_volumes(), scratch_paths()
    if volumes == paths:
        return 0
    for path in sorted(paths - volumes):
        print(f"web/Dockerfile runtime stage: add {path} to VOLUME (it is a scratch volume in web.tf)")
    for path in sorted(volumes - paths):
        print(f"web.tf scratch_paths: add {path} (the runtime image declares it as a VOLUME)")
    return 1


if __name__ == "__main__":
    sys.exit(main())
