"""Real generated module/API application: typed data, HTTP, signed boot, source drift and rollback."""

import hashlib
import http.cookiejar
import io
import json
import os
from pathlib import Path
import re
import signal
import shutil
import socket
import subprocess
import sys
import time
import urllib.error
import urllib.request
import uuid
import zipfile

ROOT = Path(__file__).resolve().parents[2]
BASE = ROOT / "storage" / ("v404-app-" + uuid.uuid4().hex)
APP = BASE / "application ! and % punctuation"
APP.mkdir(parents=True)
PHP = shutil.which("php")
GIT = ["git", "-c", "safe.directory=" + ROOT.as_posix()]
tree = subprocess.check_output(GIT + ["write-tree"], cwd=ROOT, text=True).strip()
wire = subprocess.check_output(
    GIT
    + [
        "archive",
        "--format=zip",
        tree,
        "packages",
        "app",
        "config",
        "routes",
        "resources",
        "public",
        "starters",
        "autoload.php",
        "corevia",
        "composer.json",
    ],
    cwd=ROOT,
)
with zipfile.ZipFile(io.BytesIO(wire)) as archive:
    archive.extractall(APP)
(APP / "storage").mkdir()
env = {
    key: value
    for key, value in os.environ.items()
    if not key.startswith(
        (
            "APP_",
            "AUTH_",
            "DB_",
            "COREVIA_",
            "QUEUE_",
            "SQLITE_",
            "RUN_",
            "SMTP_",
            "MAIL_",
            "MODEL_",
            "AI_",
        )
    )
}
env.update(
    APP_ENV="development",
    COREVIA_PROFILE="web",
    DB_CONNECTION="sqlite",
    SQLITE_DATABASE=str(APP / "storage/data.sqlite"),
    AUTH_MFA="false",
    PYTHON=sys.executable,
)
checks = []


def cli(*arguments, success=True):
    result = subprocess.run(
        [PHP, "corevia", *arguments], cwd=APP, env=env, capture_output=True, text=True, timeout=120
    )
    if (result.returncode == 0) != success:
        raise AssertionError(
            (arguments, result.returncode, result.stdout[-2500:], result.stderr[-2000:])
        )
    checks.append(
        {
            "command": "php corevia " + " ".join(arguments),
            "exit_code": result.returncode,
            "expected_success": success,
        }
    )
    return result.stdout


cli("--version")
cli("--help")
cli("about")
cli("doctor")
cli(
    "make:crud",
    "Record",
    "--module=Operations",
    "--web",
    "--api",
    "--fields=reference:string:unique,notes:text?,quantity:integer,amount:decimal(18,4),active:boolean,email:email,day:date,occurred:datetime,uuid:uuid,metadata:json",
)
cli("migration:up", "--module=Operations", "--connection=sqlite")
cli("migration:up", "--module=Operations", "--connection=sqlite")
routes = json.loads(cli("route:list"))
api = next(
    row["path"]
    for row in routes
    if row["method"] == "GET" and row["path"].startswith("/api/") and "{" not in row["path"]
)
web = next(
    row["path"] for row in routes if row["method"] == "GET" and row["path"].endswith("/create")
)
assert "/records/records" not in api
owned = {
    str(path.relative_to(APP)): hashlib.sha256(path.read_bytes()).hexdigest()
    for path in (APP / "app/Operations").rglob("*.php")
}
cli(
    "make:crud",
    "Record",
    "--module=Operations",
    "--web",
    "--api",
    "--fields=reference:string",
    success=False,
)
assert owned == {
    str(path.relative_to(APP)): hashlib.sha256(path.read_bytes()).hexdigest()
    for path in (APP / "app/Operations").rglob("*.php")
}
cli("test:app")
cli("app:compile", "--output=storage/application.build.json", "--key-file=storage/build.key")
cli("app:verify", "--output=storage/application.build.json", "--key-file=storage/build.key")
manifest = (APP / "storage/application.build.json").read_bytes()
for relative in ["app/Operations/module.json", "resources/views/home.php", "public/index.php"]:
    file = APP / relative
    if not file.is_file():
        file = next((APP / "resources/views").rglob("*.php"))
    original = file.read_bytes()
    try:
        file.write_bytes(original + b"\n ")
        cli(
            "app:verify",
            "--output=storage/application.build.json",
            "--key-file=storage/build.key",
            success=False,
        )
        assert (APP / "storage/application.build.json").read_bytes() == manifest
    finally:
        file.write_bytes(original)
cli("app:verify", "--output=storage/application.build.json", "--key-file=storage/build.key")
with socket.socket() as reserve:
    reserve.bind(("127.0.0.1", 0))
    port = reserve.getsockname()[1]
origin = "http://127.0.0.1:" + str(port)
env.update(
    APP_URL=origin,
    COREVIA_BUILD_ARTIFACT=str(APP / "storage/application.build.json"),
    COREVIA_BUILD_KEY_FILE=str(APP / "storage/build.key"),
)
jar = http.cookiejar.CookieJar()
client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))


def request(method, path, body=None, token=None, status=200):
    headers = {"Origin": origin}
    if body is not None:
        headers["Content-Type"] = "application/json"
    if token:
        headers["X-CSRF-Token"] = token
    message = urllib.request.Request(
        origin + path,
        method=method,
        headers=headers,
        data=json.dumps(body).encode() if body is not None else None,
    )
    try:
        response = client.open(message, timeout=8)
    except urllib.error.HTTPError as error:
        response = error
    wire = response.read().decode()
    assert response.status == status, (method, path, response.status, wire[:800])
    checks.append({"method": method, "path": path, "status": response.status})
    return wire


with (BASE / "server.log").open("wb") as log:
    server = subprocess.Popen(
        [PHP, "corevia", "serve", "--host=127.0.0.1", "--port=" + str(port)],
        cwd=APP,
        env=env,
        stdout=log,
        stderr=subprocess.STDOUT,
        start_new_session=os.name != "nt",
        creationflags=subprocess.CREATE_NEW_PROCESS_GROUP if os.name == "nt" else 0,
    )
    try:
        for attempt in range(150):
            try:
                page = request("GET", web)
                break
            except (OSError, urllib.error.URLError):
                if server.poll() is not None:
                    raise RuntimeError("Signed fixture server exited; inspect private server.log")
                time.sleep(0.05)
        else:
            raise RuntimeError("Fixture server not ready")
        token = re.search(r'name="_token" value="([a-f0-9]+)"', page).group(1)
        values = dict(
            reference="http-fixture",
            notes=None,
            quantity=3,
            amount="12345678901234.1200",
            active=False,
            email="fixture@example.test",
            day="2024-02-29",
            occurred="2024-02-29T12:30:00Z",
            uuid="550e8400-e29b-41d4-a716-446655440000",
            metadata={"nested": [True, None]},
        )
        created = json.loads(request("POST", api, values, token, 201))
        row = created.get("data", created)
        assert row["amount"] == values["amount"] and row["metadata"] == values["metadata"]
        request("POST", api, values, token, 409)
        request("POST", api, {**values, "reference": "extra", "undeclared": True}, token, 422)
        request("POST", web.removesuffix("/create"), {**values, "reference": "no-csrf"}, status=419)
        request("GET", api + "/" + str(row["id"]))
        request("GET", api + "?page=0", status=422)
        request("DELETE", api + "/" + str(row["id"]), {}, token, 204)
        request("GET", api + "/" + str(row["id"]), status=404)
        for path in [
            "/.env",
            "/.git/config",
            "/storage/build.key",
            "/config/settings/database.php",
        ]:
            request("GET", path, status=404)
    finally:
        if server.poll() is None:
            if os.name == "nt":
                subprocess.run(
                    ["taskkill", "/PID", str(server.pid), "/T", "/F"],
                    capture_output=True,
                    timeout=15,
                )
            else:
                os.killpg(server.pid, signal.SIGTERM)
        server.wait(timeout=15)
env.pop("COREVIA_BUILD_ARTIFACT")
env.pop("COREVIA_BUILD_KEY_FILE")
cli("migration:down", "--module=Operations", "--connection=sqlite")
report = {
    "passed": True,
    "source_tree": tree,
    "checks": checks,
    "application": str(APP),
    "scenarios": ["module-crud", "rest-api", "signed-generated-application"],
    "limitations": [
        "SQLite and loopback HTTP only; real services and target servers are separate acceptance."
    ],
}
(BASE / "report.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
print(json.dumps({"passed": True, "checks": len(checks), "report": str(BASE / "report.json")}))
