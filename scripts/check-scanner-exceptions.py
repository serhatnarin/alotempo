#!/usr/bin/env python3
"""Fail unless every Checkov suppression matches the exception register.

Register: docs/security/scanner-exceptions.md (owner decision 2026-12-12).
"""
from __future__ import annotations

import datetime as dt
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
REGISTER = ROOT / "docs/security/scanner-exceptions.md"
ROW = re.compile(r"^\|\s*(EXC-\d{3})\s*\|\s*(CKV2?_[A-Z0-9_]+)\s*\|\s*([^|]+?)\s*\|([^|]*\|){3}\s*([^|]+?)\s*\|\s*(\d{4}-\d{2}-\d{2})\s*\|\s*$")
TF_SKIP = re.compile(r"checkov:skip=(CKV2?_[A-Z0-9_]+)\s*:.*?(EXC-\d{3})")
CFN_SKIP = re.compile(r"-\s*id:\s*(CKV2?_[A-Z0-9_]+)\s*\n\s*comment:.*?(EXC-\d{3})")


def main() -> int:
    errors: list[str] = []
    today = dt.date.today()
    register: dict[str, tuple[str, str]] = {}
    for line in REGISTER.read_text(encoding="utf-8").splitlines():
        m = ROW.match(line)
        if not m:
            continue
        exc, check, path, _, approved, review = m.groups()
        if exc in register:
            errors.append(f"{exc}: listed twice in the register")
        register[exc] = (check, path)
        if not approved.strip():
            errors.append(f"{exc}: no owner approval recorded")
        if dt.date.fromisoformat(review) < today:
            errors.append(f"{exc}: review date {review} has passed")

    files = subprocess.run(["git", "ls-files", "*.tf", "*.yaml", "*.yml"], cwd=ROOT, check=True,
                           capture_output=True, text=True).stdout.split()
    used: set[str] = set()
    for rel in files:
        text = (ROOT / rel).read_text(encoding="utf-8")
        if "checkov:skip" not in text and "checkov:" not in text:
            continue
        found = TF_SKIP.findall(text) + CFN_SKIP.findall(text)
        markers = text.count("checkov:skip=") + len(re.findall(r"^\s*-\s*id:\s*CKV", text, re.M))
        if markers != len(found):
            errors.append(f"{rel}: a Checkov suppression has no EXC-NNN register reference")
        for check, exc in found:
            used.add(exc)
            if exc not in register:
                errors.append(f"{rel}: {exc} ({check}) is not in the register")
            elif register[exc] != (check, rel):
                errors.append(f"{rel}: {exc} is registered as {register[exc]}, used as ({check}, {rel})")

    for exc in sorted(set(register) - used):
        errors.append(f"{exc}: registered but not used; remove it from the register")

    for e in errors:
        print(f"scanner-exceptions: {e}", file=sys.stderr)
    return 1 if errors else 0


if __name__ == "__main__":
    sys.exit(main())
