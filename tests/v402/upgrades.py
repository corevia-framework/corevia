"""Extend existing detached-package acceptance with the actual V4 source tags."""

import hashlib
import json
import os
import secrets
from pathlib import Path
import runpy
import subprocess
import zipfile

ROOT = Path(__file__).resolve().parents[2]
context = runpy.run_path(str(ROOT / "tests/v4/packaging.py"))
base, run, php = (context[key] for key in ["base", "run", "php"])
runtime = base / "one/runtime"


def digest(root):
    return {
        p.relative_to(root).as_posix(): hashlib.sha256(p.read_bytes()).hexdigest()
        for p in root.rglob("*")
        if p.is_file()
    }


for version in ["4.0.0", "4.0.1", "4.0.2", "4.0.3"]:
    legacy = base / ("legacy-" + version)
    archive = base / ("legacy-" + version + ".zip")
    run(
        [
            "git",
            "-c",
            "safe.directory=" + ROOT.as_posix(),
            "archive",
            "--format=zip",
            "--output=" + str(archive),
            "v" + version,
        ]
    )
    with zipfile.ZipFile(archive) as source:
        source.extractall(legacy)
    (legacy / "resources/views/customer.php").write_text(
        "<h1>Application-owned view</h1>", encoding="utf-8"
    )
    controller = legacy / "app/Http/HomeController.php"
    controller.write_bytes(
        controller.read_bytes() + b"\n// Application-owned edit retained by upgrade.\n"
    )
    (legacy / "storage/private-fixture.json").write_text(
        '{"keep":"private data"}', encoding="utf-8"
    )
    (legacy / ".env").write_text("FIXTURE_ONLY=preserved\n", encoding="utf-8")
    migrations = legacy / "database/migrations"
    migrations.mkdir(parents=True)
    (migrations / "001_baseline.json").write_text(
        json.dumps(
            {
                "id": "001_baseline",
                "up": {
                    "sqlite": [
                        "CREATE TABLE baseline_records (id INTEGER PRIMARY KEY, label TEXT NOT NULL)"
                    ]
                },
                "down": {"sqlite": ["DROP TABLE baseline_records"]},
            }
        ),
        encoding="utf-8",
    )
    run([php, "corevia", "migration:up", "--connection=sqlite"], legacy)
    if version in ["4.0.2", "4.0.3"]:
        private = legacy / "storage/admin-private.json"
        private.write_text(
            json.dumps(
                {
                    "name": "Retained administrator",
                    "email": "kept@example.test",
                    "password": secrets.token_urlsafe(28),
                }
            ),
            encoding="utf-8",
        )
        private.chmod(0o600)
        installed = json.loads(
            run([php, "corevia", "admin:install", "--credentials-file=" + str(private)], legacy)
        )
        assert installed["installed"]
        private.unlink()
        custom = legacy / "resources/views/admin/page.php"
        custom.write_bytes(
            custom.read_bytes() + b"\n<!-- Application-owned admin layout retained. -->\n"
        )

    checkout = json.loads(
        run(
            [
                php,
                "corevia",
                "flow:run",
                "checkout",
                "--input=examples/checkout.json",
                "--key=baseline-" + version,
            ],
            legacy,
        )
    )
    run_id = checkout["run_id"]
    original = digest(legacy)
    replacement = base / ("upgraded-" + version)
    receipt = json.loads(
        run(
            [
                php,
                str(ROOT / "corevia"),
                "app:upgrade",
                "--from=" + str(legacy),
                "--output=" + str(replacement),
                "--runtime-path=" + str(runtime),
                "--offline",
            ]
        )
    )
    assert receipt["staged"] and receipt["legacy_version"] == version
    assert digest(legacy) == original
    if version in ["4.0.2", "4.0.3"]:
        for name in [
            "config/scaffolds.json",
            "storage/admin-installation.json",
            "resources/views/admin/page.php",
        ]:
            assert (legacy / name).read_bytes() == (replacement / name).read_bytes(), name
        account = json.loads(
            run([php, "corevia", "admin:user:status", "--email=kept@example.test"], replacement)
        )
        assert (
            account["name"] == "Retained administrator"
            and account["roles"] == ["superadmin"]
            and account["active"]
        )

    for name in [
        "resources/views/customer.php",
        "app/Http/HomeController.php",
        "storage/private-fixture.json",
        ".env",
    ]:
        assert (legacy / name).read_bytes() == (replacement / name).read_bytes()
    state = json.loads(run([php, "corevia", "flow:show", run_id], replacement))
    assert state["state"] == checkout["state"] and state["steps"] == checkout["steps"]
    status = json.loads(
        run([php, "corevia", "migration:status", "--connection=sqlite"], replacement)
    )
    assert status["applied"] == ["001_baseline"] and status["pending"] == []
    same = json.loads(
        run(
            [
                php,
                "corevia",
                "flow:run",
                "checkout",
                "--input=examples/checkout.json",
                "--key=baseline-" + version,
            ],
            replacement,
        )
    )
    assert same["run_id"] == run_id and same["state"] == checkout["state"]
    # The retained original remains an executable rollback copy with its matching DB.
    rollback = json.loads(run([php, "corevia", "flow:show", run_id], legacy))
    assert rollback["state"] == checkout["state"]
    fork = legacy / "packages/core/src/Version.php"
    fork.write_bytes(fork.read_bytes() + b"\n// Local framework fork.\n")
    refused = base / ("refused-" + version)
    run(
        [
            php,
            str(ROOT / "corevia"),
            "app:upgrade",
            "--from=" + str(legacy),
            "--output=" + str(refused),
            "--runtime-path=" + str(runtime),
            "--offline",
        ],
        success=False,
    )
    assert not refused.exists()
    print(
        "PASS actual V"
        + version
        + " edited-app upgrade, persisted flow/idempotency/migrations, rollback and fork refusal"
    )

print(
    json.dumps(
        {
            "passed": True,
            "historical_versions": ["4.0.0", "4.0.1", "4.0.2", "4.0.3"],
            "artifacts": str(base),
        }
    )
)

from support import cleanup

print(json.dumps({"fixtures_removed": cleanup(ROOT, base)}))
