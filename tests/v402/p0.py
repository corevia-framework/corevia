"""P0 acceptance: actual CLI/generated app boot and isolated SQLite migrations."""

import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import uuid

ROOT = Path(__file__).resolve().parents[2]
BASE = ROOT / "storage" / ("v402-p0-" + uuid.uuid4().hex)
BASE.mkdir(parents=True)
APP = BASE / "app"
APP.mkdir()
for folder in [
    "packages",
    "config",
    "routes",
    "resources",
    "public",
    "starters",
    "app",
    "protocol",
]:
    shutil.copytree(ROOT / folder, APP / folder)
for name in ["autoload.php", "corevia", "composer.json"]:
    shutil.copyfile(ROOT / name, APP / name)
(APP / "storage").mkdir()
php = os.environ.get("COREVIA_PHP") or shutil.which("php")
env = {
    k: v
    for k, v in os.environ.items()
    if not k.startswith(("APP_", "AUTH_", "AI_", "COREVIA_", "DB_", "SMTP_", "MAIL_"))
}
env.update(APP_ENV="development", SQLITE_DATABASE=str(APP / "storage/data.sqlite"))
checks = 0


def run(*arguments, good=True):
    global checks
    result = subprocess.run(
        [php, "corevia", *arguments], cwd=APP, env=env, capture_output=True, text=True, timeout=30
    )
    if good and result.returncode:
        raise AssertionError(repr(arguments) + "\n" + result.stdout + result.stderr)
    if not good and result.returncode == 0:
        raise AssertionError("Expected failure: " + repr(arguments))
    checks += 1
    return result.stdout, result.stderr


def value(*arguments):
    return json.loads(run(*arguments)[0])


run("list")
run("route:list")
run("help", "make:module")
run("make:module", "Preview", "--dry-run")
assert not (APP / "app/Preview").exists()
run("make:module", "Inventory")
run("make:action", "ProcessProduct", "--module=Inventory")
run("make:flow", "ProductPipeline", "--module=Inventory")
health = value("modules")
assert health["inventory"]["status"] == "healthy", health
assert health["orders"]["status"] == "healthy", health
assert "inventory.product_pipeline" in value("flow:list")
input_file = BASE / "input.json"
input_file.write_text('{"name":"test"}', encoding="utf-8")
result = value(
    "flow:run", "inventory.product_pipeline", "--input=" + str(input_file), "--key=generated"
)
assert result["status"] == "completed", result
assert result["state"]["executed"] == ["App\\Inventory\\Actions\\ProcessProduct"]
assert (
    value(
        "flow:run", "inventory.product_pipeline", "--input=" + str(input_file), "--key=generated"
    )["run_id"]
    == result["run_id"]
)
before = (APP / "config/scaffolds.json").read_bytes()
for args in [
    ("make:module", "Inventory"),
    ("make:action", "ProcessProduct", "--module=Inventory"),
    ("make:flow", "Broken", "--module=Missing"),
    ("make:module", "../Escape"),
    ("make:action", "Class", "--module=Inventory"),
    ("make:module", "Other", "--unknown"),
    ("make:module", "Other", "--priority=bad"),
]:
    run(*args, good=False)
assert (APP / "config/scaffolds.json").read_bytes() == before
(APP / "app/Inventory/untrusted.php").write_text(
    '<?php file_put_contents(__DIR__."/UNTRUSTED_EXECUTED","bad");', encoding="utf-8"
)
run("modules")
assert not (APP / "app/Inventory/UNTRUSTED_EXECUTED").exists()

run(
    "make:migration",
    "CreateProductsTable",
    "--module=Inventory",
    "--fields=name:string,price:decimal(10,2),active:boolean",
)
status = value("migration:status", "--module=Inventory")
assert len(status["scopes"]["Inventory"]["pending"]) == 1
applied = value("migrate", "--module=Inventory")
assert len(applied["scopes"]["Inventory"]["executed"]) == 1
assert value("migrate", "--module=Inventory")["scopes"]["Inventory"]["executed"] == []
run(
    "make:migration",
    "AddNote",
    "--module=Inventory",
    "--table=products",
    "--add",
    "--fields=note:string?",
)
run("migrate", "--module=Inventory")
run("migrate:rollback", "--module=Inventory")
assert len(value("migrate:status", "--module=Inventory")["scopes"]["Inventory"]["pending"]) == 1
run("migrate", "--module=Inventory")
file = next((APP / "app/Inventory/database/migrations").glob("*Create*"), None)
files = sorted((APP / "app/Inventory/database/migrations").glob("*.json"))
original = files[0].read_bytes()
data = json.loads(original)
data["up"]["sqlite"][0] += " "
files[0].write_text(json.dumps(data), encoding="utf-8")
run("migration:status", "--module=Inventory", good=False)
files[0].write_bytes(original)
run("make:migration", "CreateProductsTable", "--module=Inventory", good=False)
run("make:migration", "Bad", "--create=bad;DROP", "--fields=name:string", good=False)
run("migration:down", "--module=Inventory", "--steps=2")
assert value("migration:status", "--module=Inventory")["scopes"]["Inventory"]["applied"] == []

# New declarations are scoped; unrelated files are not included in discovery.
run("make:module", "Disabled", "--disabled")
assert value("modules")["disabled"]["status"] == "disabled"
run("make:module", "MissingDependency", "--depends=absent")
health = value("modules")
assert (
    health["missingdependency"]["status"] == "failed" and health["inventory"]["status"] == "healthy"
)
run("make:module", "CycleA", "--depends=cycleb")
run("make:module", "CycleB", "--depends=cyclea")
health = value("modules")
assert health["cyclea"]["status"] == health["cycleb"]["status"] == "failed"
assert health["orders"]["status"] == "healthy"
out, err = run("make:modul", good=False)
assert "Did you mean" in err and "Stack trace" not in err
print(json.dumps({"passed": True, "checks": checks, "fixture": str(APP)}))

# Canonical profiles preserve independent modules despite invalid generated declarations.
env["COREVIA_PROFILE"] = "web"
health = value("modules")
assert health["inventory"]["status"] == "healthy"
assert health["cyclea"]["status"] == health["cycleb"]["status"] == "failed"
run("make:module", "Dependent", "--depends=disabled")
assert value("modules")["dependent"]["status"] == "failed"
run("make:module", "First", "--priority=-10")
order = value("app:graph")["plan"]["order"]
assert order.index("first") < order.index("inventory")
run("make:module", "InvalidClass")
file = APP / "app/InvalidClass/InvalidClassModule.php"
file.write_text("<?php namespace App\\InvalidClass; class InvalidClassModule {}", encoding="utf-8")
assert value("modules")["invalidclass"]["status"] == "failed"
assert value("modules")["inventory"]["status"] == "healthy"
del env["COREVIA_PROFILE"]
run("make:module", "Other")
run("make:migration", "CreateOtherTable", "--module=Other", "--create=other_records")
run("migrate", "--module=Other")
assert value("migration:status", "--module=Inventory")["scopes"]["Inventory"]["applied"] == []
duplicate = APP / "app/Other/database/migrations/duplicate.json"
source = next((APP / "app/Other/database/migrations").glob("*.json"))
duplicate.write_bytes(source.read_bytes())
run("migration:status", "--module=Other", good=False)
duplicate.unlink()
print(
    json.dumps({"passed": True, "checks": checks, "canonical_profile_and_module_isolation": True})
)

run("make:action", "PreviewLegacy", "--dry-run")
assert not (APP / "app/Generated/Actions/PreviewLegacy.php").exists()
run("about", "--unknown", good=False)
commands = APP / "app/Commands"
commands.mkdir()
command_file = commands / "InspectFixture.php"
command_file.write_text(
    """<?php
namespace App\\Commands;
file_put_contents(__DIR__.'/command-loaded', 'explicit invocation only');
final class InspectFixture implements \\Corevia\\Cli\\ApplicationCommand {
 public function run(\\Corevia\\Cli\\CommandInput $input): array {
  return ['message'=>$input->argument(0), 'limit'=>$input->integer('limit', 10, 1, 100)];
 }
}
""",
    encoding="utf-8",
)
manifest_file = APP / "config/scaffolds.json"
manifest = json.loads(manifest_file.read_text())
manifest["commands"]["fixture:inspect"] = {
    "class": "App\\Commands\\InspectFixture",
    "description": "Fixture command",
    "options": {"limit": "value"},
    "arguments": {"min": 1, "max": 1},
}
manifest_file.write_text(json.dumps(manifest), encoding="utf-8")
run("list")
run("help", "fixture:inspect")
assert not (commands / "command-loaded").exists()
assert value("fixture:inspect", "hello", "--limit", "3") == {"message": "hello", "limit": 3}
run("fixture:inspect", "hello", "--limit=bad", good=False)
run("fixture:inspect", good=False)
print(json.dumps({"passed": True, "checks": checks, "extensions_and_preview": True}))

from support import cleanup

print(json.dumps({"fixtures_removed": cleanup(ROOT, BASE)}))
