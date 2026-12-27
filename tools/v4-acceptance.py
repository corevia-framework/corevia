"""Local V4 evidence runner. Passing fixtures never grants provider/hosting acceptance."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import time

from release_version import framework_version

ROOT = Path(__file__).resolve().parent.parent


def source():
    unstaged = subprocess.run(
        ["git", "-c", f"safe.directory={ROOT.as_posix()}", "diff", "--quiet"], cwd=ROOT
    )
    if unstaged.returncode:
        raise ValueError(
            "Stage intended tracked source changes before acceptance; packages are built from the Git index."
        )
    result = subprocess.run(
        ["git", "-c", f"safe.directory={ROOT.as_posix()}", "ls-files", "-z"],
        cwd=ROOT,
        capture_output=True,
        check=True,
    )
    files = {}
    for name in sorted(set(result.stdout.decode("utf-8").split("\0")) - {""}):
        path = ROOT / name
        if path.is_symlink() or not path.is_file():
            raise ValueError("Acceptance requires regular existing indexed source: " + name)
        files[name] = hashlib.sha256(path.read_bytes()).hexdigest()
    encoded = json.dumps(files, sort_keys=True, separators=(",", ":")).encode()
    return {"sha256": hashlib.sha256(encoded).hexdigest(), "files": files}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--output", required=True, help="New private directory under repository storage/"
    )
    parser.add_argument("--browser", action="store_true")
    parser.add_argument(
        "--security-audit",
        action="store_true",
        help="Require current online advisory checks for Composer and all frontend/tool lockfiles",
    )
    parser.add_argument(
        "--auth-ui",
        action="store_true",
        help="Rebuild/verify assets and test all auth stacks, locales, themes and storage modes",
    )
    parser.add_argument(
        "--mobile",
        action="store_true",
        help="Require Dart analysis/unit tests and actual JS/Dart/PHP offline HTTP acceptance",
    )
    parser.add_argument(
        "--ai-ui",
        action="store_true",
        help="Test the common AI page across all UI stacks with multilingual accessibility, streaming and cancellation fixtures",
    )
    parser.add_argument(
        "--passkeys",
        action="store_true",
        help="Install/audit locked optional test dependencies and run real WebAuthn virtual-authenticator tests",
    )
    parser.add_argument(
        "--worker-endurance",
        action="store_true",
        help="Explicit bounded PHP/SQLite lifecycle soak plus actual killed-worker recovery",
    )
    parser.add_argument("--soak-seconds", type=int, default=60)
    parser.add_argument(
        "--services",
        action="store_true",
        help="Explicit disposable SQL service tests; never reads application credentials",
    )
    args = parser.parse_args()
    target = Path(args.output)
    if not target.is_absolute():
        target = ROOT / target
    storage = (ROOT / "storage").resolve()
    resolved = target.resolve()
    if (
        resolved == storage
        or not resolved.is_relative_to(storage)
        or target.exists()
        or target.is_symlink()
    ):
        raise ValueError("Use a new directory strictly inside repository storage/.")
    for parent in target.parents:
        if parent.is_symlink():
            raise ValueError("Acceptance output cannot traverse symlinks.")
        if parent == ROOT:
            break
    baseline = source()
    target.mkdir(parents=True, mode=0o700)
    php = shutil.which("php")
    composer = shutil.which("composer")
    if not php or not composer:
        raise RuntimeError("PHP and Composer must be on PATH.")
    composer_phar = Path(composer).parent / "composer.phar"
    composer_command = [php, str(composer_phar)] if composer_phar.exists() else [composer]
    env = {
        key: value
        for key, value in os.environ.items()
        if not key.startswith(("APP_", "AUTH_", "AI_", "MODEL_", "DB_", "SMTP_", "MAIL_"))
    }
    env["PYTHON"] = sys.executable
    count = int(env.get("GIT_CONFIG_COUNT", "0"))
    env.update(
        {
            "GIT_CONFIG_COUNT": str(count + 1),
            f"GIT_CONFIG_KEY_{count}": "safe.directory",
            f"GIT_CONFIG_VALUE_{count}": ROOT.as_posix(),
            "APP_ENV": "development",
            "COREVIA_DB_TESTS": "0",
        }
    )
    checks = [
        ("source-format", ["node", "tools/format.mjs", "--check"], {}),
        ("formatter-regressions", ["node", "--test", "tests/v403/formatting.mjs"], {}),
        ("advisory-gate-regressions", [sys.executable, "tests/v404/security-audit.py"], {}),
        ("v404-concurrent-migrations", [sys.executable, "tests/v404/migrations.py"], {}),
        ("v404-application", [sys.executable, "tests/v404/application.py"], {}),
        (
            "v404-static-analysis",
            [
                php,
                "tools/static-analysis/vendor/bin/phpstan",
                "analyse",
                "--configuration=tools/static-analysis/phpstan.neon",
                "--no-progress",
            ],
            {},
        ),
        ("composer-validate", composer_command + ["validate", "--strict"], {}),
        ("php-lint", composer_command + ["lint"], {}),
        ("php-regression", composer_command + ["test"], {}),
        ("root-composer-project", [sys.executable, "tests/v402/composer-demo.py"], {}),
        ("v4-release-gates", [php, "tests/v4/release.php"], {}),
        ("sqlite-concurrency", [sys.executable, "tests/v4/concurrency.py"], {}),
        ("live-remote-cancellation", [sys.executable, "tests/v4/cancel-http.py"], {}),
        ("cross-runtime-budgets", [sys.executable, "tests/v4/cross-runtime.py"], {}),
        ("outbound-http-budgets", [sys.executable, "tests/v4/outbound-http.py"], {}),
        ("architecture", [sys.executable, "tools/architecture.py"], {}),
        ("v3-api-compatibility", [sys.executable, "tests/v4/compatibility.py"], {}),
        ("v3-backup-restoration", [sys.executable, "tests/v4/persistence.py"], {}),
        ("distribution-upgrades", [sys.executable, "tests/v4/phase-b.py"], {}),
        (
            "javascript-sdk",
            [
                "node",
                "--test",
                *[
                    p.relative_to(ROOT).as_posix()
                    for p in sorted((ROOT / "sdk/js/test").glob("*.test.js"))
                ],
            ],
            {},
        ),
        (
            "python-sdk",
            [sys.executable, "-m", "unittest", "discover", "-s", "sdk/python/tests"],
            {"PYTHONPATH": "sdk/python"},
        ),
    ]
    checks.extend(
        [
            ("v403-admin-crud", [sys.executable, "tests/v403/admin-crud.py"], {}),
            ("v403-regressions", [sys.executable, "tests/v403/regressions.py"], {}),
            ("v402-errors", [sys.executable, "tests/v402/error-pages.py"], {}),
            ("v402-p0", [sys.executable, "tests/v402/p0.py"], {}),
            ("v402-mvc", [sys.executable, "tests/v402/mvc.py"], {}),
            ("v402-admin", [sys.executable, "tests/v402/admin.py"], {}),
            (
                "v402-admin-tailwind",
                [sys.executable, "tests/v402/admin.py"],
                {"COREVIA_ADMIN_STACK": "tailwind", "COREVIA_ADMIN_LEGACY": "1"},
            ),
            ("v402-queue", [sys.executable, "tests/v402/queue.py"], {}),
            ("v402-upgrades", [sys.executable, "tests/v402/upgrades.py"], {}),
        ]
    )
    if args.security_audit:
        checks.append(
            (
                "python-dev-advisories",
                [
                    sys.executable,
                    "-m",
                    "pip_audit",
                    "-r",
                    "tools/requirements-format.txt",
                    "-r",
                    "tools/requirements-audit.txt",
                    "--format=json",
                    "--strict",
                ],
                {},
            )
        )
        checks.append(
            (
                "security-advisories",
                [
                    sys.executable,
                    "tools/security-audit.py",
                    "--output=" + str(target / "security-audit"),
                ],
                {},
            )
        )
    if args.worker_endurance:
        checks.append(
            (
                "worker-endurance",
                [
                    sys.executable,
                    "tests/v4/worker-endurance.py",
                    "--seconds=" + str(args.soak_seconds),
                    "--output=" + str(target / "worker-endurance"),
                ],
                {},
            )
        )
    if args.mobile:
        dart = os.environ.get("COREVIA_DART") or shutil.which("dart")
        cached = (
            ROOT / "storage/dart-tools/dart-sdk/bin" / ("dart.exe" if os.name == "nt" else "dart")
        )
        if not dart and cached.is_file():
            dart = str(cached)
        if not dart:
            raise RuntimeError(
                "Mobile acceptance requires a Dart SDK; a missing runtime is not a pass."
            )
        checks.extend(
            [
                ("dart-analysis", [dart, "analyze", "sdk/dart"], {}),
                ("dart-offline-queue", [dart, "run", "sdk/dart/test/sync.dart"], {}),
                (
                    "native-sync-http",
                    [sys.executable, "tests/v4/sync-http.py"],
                    {"COREVIA_DART": dart},
                ),
            ]
        )
    if args.browser:
        browser_package = target / "browser-distribution"
        browser_app = browser_package / "application"
        checks.extend(
            [
                (
                    "workspace-package",
                    [sys.executable, "tools/v4-package.py", "--output=" + str(browser_package)],
                    {},
                ),
                (
                    "workspace-install",
                    composer_command
                    + [
                        "--working-dir=" + str(browser_app),
                        "install",
                        "--no-interaction",
                        "--no-scripts",
                        "--no-plugins",
                    ],
                    {"COMPOSER_ROOT_VERSION": framework_version()},
                ),
                (
                    "workspace-browser",
                    ["node", "tests/v4/workspace-browser.mjs", str(browser_app)],
                    {},
                ),
            ]
        )
    if args.services:
        for suite in ["service-contracts"]:
            checks.append(
                (
                    "services-" + suite,
                    [php, "tests/v4/" + suite + ".php"],
                    {"COREVIA_DB_TESTS": "1"},
                )
            )
    if args.auth_ui:
        checks.append(("auth-assets", ["node", "tools/build-auth-starters.mjs", "--check"], {}))
        for name, sql, crypto, accessibility in [
            ("auth-json-accessibility", "0", "0", "1"),
            ("auth-json-identity", "0", "1", "0"),
            ("auth-sql-identity", "1", "1", "0"),
        ]:
            checks.append(
                (
                    name,
                    ["node", "tests/v3/auth-browser.mjs"],
                    {
                        "COREVIA_AUTH_STACK": "",
                        "COREVIA_AUTH_SQL": sql,
                        "COREVIA_AUTH_CRYPTO": crypto,
                        "COREVIA_AUTH_A11Y": accessibility,
                    },
                )
            )
    if args.ai_ui:
        for stack in ["bootstrap", "tailwind", "react"]:
            checks.append(
                (
                    "ai-ui-" + stack,
                    ["node", "tests/v3/ai-browser.mjs"],
                    {"COREVIA_AI_STACK": stack, "COREVIA_AI_A11Y": "1"},
                )
            )
    if args.passkeys:
        optional = ROOT / "tests/v4/passkey-dependencies"
        for name, command in [
            (
                "passkey-dependencies",
                ["install", "--no-interaction", "--no-scripts", "--no-plugins", "--prefer-dist"],
            ),
            ("passkey-metadata", ["validate", "--strict"]),
            ("passkey-advisories", ["audit", "--locked"]),
        ]:
            checks.append(
                (name, composer_command + ["--working-dir=" + str(optional), *command], {})
            )
        checks.append(("passkey-minimum", [php, "tests/v402/passkey-minimum.php"], {}))
        checks.append(
            (
                "passkey-browser",
                ["node", "tests/v4/passkey-browser.mjs"],
                {"COREVIA_PASSKEY_AUTOLOAD": str(optional / "vendor/autoload.php")},
            )
        )
    report = {
        "format": 1,
        "source": baseline,
        "checks": [],
        "release_ready": False,
        "runtimes": {
            "python": sys.version.split()[0],
            "php": subprocess.run(
                [php, "-r", "echo PHP_VERSION;"], capture_output=True, text=True, check=True
            ).stdout,
            "node": subprocess.run(
                ["node", "--version"], capture_output=True, text=True, check=True
            ).stdout.strip(),
        },
        "unmet_release_gates": [
            "Required GitHub CI on the actual release commit; release:check combines separate local/CI evidence"
        ],
        "deferred_target_checks": json.loads(
            (ROOT / "docs/v4/acceptance.json").read_text(encoding="utf-8")
        )["deferred_checks"],
    }
    for name, command, overrides in checks:
        started = time.monotonic()
        timeout_seconds = max(600, args.soak_seconds + 60) if name == "worker-endurance" else 600
        try:
            with (target / (name + ".log")).open("wb") as log:
                completed = subprocess.run(
                    command,
                    cwd=ROOT,
                    env={**env, **overrides},
                    stdout=log,
                    stderr=subprocess.STDOUT,
                    timeout=timeout_seconds,
                )
            entry = {"name": name, "exit_code": completed.returncode}
        except (OSError, subprocess.TimeoutExpired) as error:
            entry = {"name": name, "exit_code": -1, "error_type": type(error).__name__}
        entry["seconds"] = round(time.monotonic() - started, 3)
        entry["timeout_seconds"] = timeout_seconds
        entry["environment_interruption_suspected"] = entry["seconds"] > timeout_seconds + 30
        report["checks"].append(entry)
        print(("PASS " if entry["exit_code"] == 0 else "FAIL ") + name, flush=True)
    report["source_unchanged"] = source() == baseline
    report["local_passed"] = report["source_unchanged"] and all(
        check["exit_code"] == 0 for check in report["checks"]
    )
    (target / "report.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print("Private evidence: " + str(target / "report.json"), flush=True)
    print("Release acceptance remains incomplete; see unmet_release_gates.", flush=True)
    return 0 if report["local_passed"] else 1


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (ValueError, RuntimeError, subprocess.CalledProcessError) as error:
        print(str(error), file=sys.stderr)
        raise SystemExit(1)
