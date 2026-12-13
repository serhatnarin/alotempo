#!/usr/bin/env python3
"""Validates operations requests (ADR-0047) and prints each one's artisan argv.

A request is a JSON file under infra/ops/requests/<environment>/, committed
like any other change. Only the commands below are allowed, and every
argument must match its pattern; requests never carry personal data.

Usage: request-to-command.py FILE...   (prints one JSON argv per line)
Exit status 1 if any file is invalid (used by the pre-commit hook too).
"""
import json
import re
import sys
import unicodedata

SLUG = re.compile(r"[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])?")
HOST = re.compile(r"(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}")
UUID = re.compile(r"[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}")
NAME_PUNCTUATION = set(" .,&'-")


def display_name(value: str) -> bool:
    return 2 <= len(value) <= 80 and all(
        unicodedata.category(c)[0] in "LN" or c in NAME_PUNCTUATION for c in value
    ) and value == value.strip()


def tenant_provision(args: dict) -> list[str]:
    expect(args, {"slug", "name", "host", "locale"})
    check(SLUG.fullmatch(args["slug"]), "slug: 1-40 characters of a-z, 0-9 and inner hyphens")
    check(display_name(args["name"]), "name: 2-80 letters, digits, spaces or . , & ' -")
    check(HOST.fullmatch(args["host"]), "host: a lower-case host name")
    check(args["locale"] in ("en", "tr"), "locale: en or tr")
    return ["tenant:provision", args["slug"], args["name"], args["host"], f"--locale={args['locale']}"]


def audit_verify(args: dict) -> list[str]:
    expect(args, {"tenant"})
    check(UUID.fullmatch(args["tenant"]), "tenant: a lower-case UUID")
    return ["audit:verify", args["tenant"]]


IDENTITY_CENTER_USER = re.compile(r"[0-9a-f-]{10,64}")


def platform_staff(args: dict) -> list[str]:
    expect(args, {"action", "user"})
    check(args["action"] in ("allow", "disable"), "action: allow or disable")
    check(IDENTITY_CENTER_USER.fullmatch(args["user"]), "user: an IAM Identity Center user id (opaque, never an e-mail)")
    return ["platform:staff", args["action"], args["user"]]


COMMANDS = {"tenant:provision": tenant_provision, "audit:verify": audit_verify, "platform:staff": platform_staff}


class Invalid(Exception):
    pass


def check(ok: object, message: str) -> None:
    if not ok:
        raise Invalid(message)


def expect(args: dict, keys: set[str]) -> None:
    check(isinstance(args, dict) and set(args) == keys, f"arguments must be exactly {sorted(keys)}")
    check(all(isinstance(v, str) for v in args.values()), "every argument is a string")


def main(paths: list[str]) -> int:
    status = 0
    for path in paths:
        try:
            with open(path, encoding="utf-8") as handle:
                request = json.load(handle)
            check(isinstance(request, dict) and set(request) == {"command", "arguments"},
                  'a request is {"command": ..., "arguments": {...}}')
            check(request["command"] in COMMANDS, f"command must be one of {sorted(COMMANDS)}")
            print(json.dumps(COMMANDS[request["command"]](request["arguments"]), ensure_ascii=False))
        except (Invalid, ValueError, OSError) as error:
            print(f"{path}: {error}", file=sys.stderr)
            status = 1
    return status


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
