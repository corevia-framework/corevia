"""Audit existing lockfiles without installing/upgrading packages. Registry failures fail the gate."""

import argparse
from datetime import datetime, timezone
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import uuid

ROOT = Path(__file__).resolve().parents[1]


def outcome(kind, code, wire):
    """Require both successful execution and a recognizable, clean advisory response."""
    try:
        data = json.loads(wire)
        if not isinstance(data, dict):
            raise ValueError("Invalid audit response")
        if kind == "composer":
            advisories = data["advisories"]
            if not isinstance(advisories, (dict, list)):
                raise ValueError("Invalid Composer advisories")
            count = (
                sum(len(rows) for rows in advisories.values())
                if isinstance(advisories, dict)
                else len(advisories)
            )
            # A missing registry must not silently become a clean audit.
            unavailable = bool(data.get("unreachable"))
            abandoned = bool(data.get("abandoned"))
        else:
            counts = data["metadata"]["vulnerabilities"]
            values = [counts[name] for name in ("info", "low", "moderate", "high", "critical")]
            if any(type(value) is not int or value < 0 for value in values):
                raise ValueError("Invalid npm vulnerability counts")
            count = sum(values)
            if counts.get("total") != count:
                raise ValueError("Inconsistent npm vulnerability counts")
            unavailable = bool(data.get("error"))
            abandoned = False
        return {
            "status": (
                "PASS" if code == 0 and count == 0 and not unavailable and not abandoned else "FAIL"
            ),
            "advisories": count,
            "abandoned": abandoned,
            "registry_unavailable": unavailable,
            "exit_code": code,
        }
    except (ValueError, KeyError, TypeError, AttributeError):
        return {
            "status": "FAIL",
            "advisories": None,
            "exit_code": code,
            "reason": "Audit did not return a recognized advisory report.",
        }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", default="storage/security-audit-" + uuid.uuid4().hex)
    args = parser.parse_args()
    target = Path(args.output)
    if not target.is_absolute():
        target = ROOT / target
    storage = (ROOT / "storage").resolve()
    if (
        target.exists()
        or target.is_symlink()
        or target.resolve() == storage
        or not target.resolve().is_relative_to(storage)
    ):
        raise ValueError("Use a new private directory strictly inside storage/.")
    for parent in target.parents:
        if parent.is_symlink():
            raise ValueError("Audit output must not traverse symlinks.")
        if parent == ROOT:
            break
    target.mkdir(mode=0o700, parents=True)
    php, composer, npm, node = (shutil.which(name) for name in ("php", "composer", "npm", "node"))
    if not all((php, composer, npm, node)):
        raise RuntimeError("Development audit requires PHP, Composer, Node.js and npm on PATH.")
    phar = Path(composer).parent / "composer.phar"
    composer_command = [php, str(phar)] if phar.is_file() else [composer]
    npm_cli = Path(npm).parent / "node_modules/npm/bin/npm-cli.js"
    npm_command = [node, str(npm_cli)] if npm_cli.is_file() else [npm]
    environment = {
        key: value
        for key, value in os.environ.items()
        if not key.startswith(("APP_", "AUTH_", "DB_", "SMTP_", "MAIL_", "COMPOSER_AUTH"))
    }
    checks = []
    entries = [
        ("composer-static-analysis", "composer", "tools/static-analysis/composer.lock"),
        ("composer-root", "composer", "composer.lock"),
        ("composer-passkeys", "composer", "tests/v4/passkey-dependencies/composer.lock"),
        ("npm-tools", "npm", "tools/package-lock.json"),
    ]
    entries += [
        ("npm-" + stack, "npm", "starters/auth/stacks/" + stack + "/package-lock.json")
        for stack in ("bootstrap", "tailwind", "react")
    ]
    for name, kind, relative in entries:
        lock = ROOT / relative
        raw = lock.read_bytes()
        data = json.loads(raw)
        entry = {"name": name, "lock": relative, "sha256": hashlib.sha256(raw).hexdigest()}
        if kind == "composer" and data.get("packages") == [] and data.get("packages-dev") == []:
            entry.update(
                status="NOT APPLICABLE",
                advisories=0,
                reason="The lock explicitly contains no third-party packages; Composer exits nonzero for an empty audit.",
            )
        else:
            command = (
                composer_command
                + [
                    "--no-plugins",
                    "--no-scripts",
                    "--no-interaction",
                    "audit",
                    "--locked",
                    "--format=json",
                ]
                if kind == "composer"
                else npm_command + ["audit", "--package-lock-only", "--json"]
            )
            try:
                result = subprocess.run(
                    command, cwd=lock.parent, env=environment, capture_output=True, timeout=180
                )
                (target / (name + ".json")).write_bytes(result.stdout)
                (target / (name + ".stderr.log")).write_bytes(result.stderr)
                entry.update(outcome(kind, result.returncode, result.stdout))
            except (OSError, subprocess.TimeoutExpired) as error:
                entry.update(status="FAIL", reason=type(error).__name__, advisories=None)
        checks.append(entry)
        print(entry["status"] + " " + name, flush=True)
    report = {
        "format": 1,
        "time_utc": datetime.now(timezone.utc).isoformat(),
        "checks": checks,
        "passed": all(row["status"] in ("PASS", "NOT APPLICABLE") for row in checks),
        "scope": "Online advisory data for six existing lockfiles; no runtime exploitation or security certification.",
    }
    (target / "report.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print("Private audit: " + str(target / "report.json"))
    return 0 if report["passed"] else 1


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (OSError, ValueError, RuntimeError) as error:
        print("Security audit failed: " + str(error), file=sys.stderr)
        raise SystemExit(1)
