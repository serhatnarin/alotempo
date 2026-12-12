#!/usr/bin/env python3
"""Prove the release roles can make every call a release needs.

Simulates each call in infra/release/permission-contract.json against the
live plan and apply roles with IAM SimulatePrincipalPolicy (identity
policies, permissions boundary and SCPs) and fails on any denial, so a
missing permission is caught in CI instead of during an approved apply.

Usage: check-release-permissions.py <account-id> <environment> <region>
Needs AWS credentials for that account that may call
iam:SimulatePrincipalPolicy on /alotempo/ roles.
"""
from __future__ import annotations

import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
CONTRACT = ROOT / "infra/release/permission-contract.json"
BATCH = 10


def fill(text: str, values: dict[str, str]) -> str:
    return re.sub(r"\$\{(\w+)\}", lambda m: values[m.group(1)], text)


def simulate(role_arn: str, actions: list[str], resources: list[str], context: dict[str, str]) -> list[str]:
    command = [
        "aws", "iam", "simulate-principal-policy", "--output", "json",
        "--policy-source-arn", role_arn,
        "--action-names", *actions,
        "--resource-arns", *resources,
    ]
    if context:
        command += ["--context-entries", json.dumps([
            {"ContextKeyName": k, "ContextKeyValues": [v], "ContextKeyType": "string"} for k, v in context.items()
        ])]
    result = json.loads(subprocess.run(command, check=True, capture_output=True, text=True).stdout)
    denied = []
    for evaluation in result["EvaluationResults"]:
        rows = evaluation.get("ResourceSpecificResults") or [
            {"EvalResourceName": evaluation["EvalResourceName"], "EvalResourceDecision": evaluation["EvalDecision"]}
        ]
        for row in rows:
            if row["EvalResourceDecision"] != "allowed":
                denied.append(f'{evaluation["EvalActionName"]} on {row["EvalResourceName"]}: {row["EvalResourceDecision"]}')
    return denied


def main() -> int:
    if len(sys.argv) != 4:
        print(__doc__, file=sys.stderr)
        return 2
    account, env, region = sys.argv[1:]
    if not re.fullmatch(r"\d{12}", account):
        print("account id must be 12 digits", file=sys.stderr)
        return 2
    contract = json.loads(CONTRACT.read_text(encoding="utf-8"))
    failures: list[str] = []
    checked = 0
    for call in contract["calls"]:
        for role in call["roles"]:
            values = {"account": account, "env": env, "region": region, "role": role}
            role_arn = fill(contract["roles"][role], values)
            resources = [fill(r, values) for r in call["resources"]]
            # Keys every real request carries; the guardrail SCPs test them.
            context = {"aws:RequestedRegion": region, "aws:PrincipalArn": role_arn}
            context.update({k: fill(v, values) for k, v in call.get("context", {}).items()})
            for i in range(0, len(call["actions"]), BATCH):
                actions = call["actions"][i:i + BATCH]
                checked += len(actions) * len(resources)
                for denial in simulate(role_arn, actions, resources, context):
                    failures.append(f"{role} ({call['why']}): {denial}")
    for failure in failures:
        print(f"DENIED {failure}")
    print(f"{checked} release calls simulated, {len(failures)} denied.")
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
