"""Install the candidate from offline Composer/Git archives, then build a real authenticated demo."""

from pathlib import Path
import http.cookiejar, json, os, re, secrets, shutil, socket, subprocess, sys, time, urllib.request, urllib.error, urllib.parse

ROOT = Path(__file__).resolve().parents[2]
php = os.environ.get("COREVIA_PHP") or shutil.which("php")
env = {
    k: v
    for k, v in os.environ.items()
    if not k.startswith(("APP_", "AUTH_", "AI_", "COREVIA_", "DB_", "SMTP_", "MAIL_", "MODEL_"))
}
env.update(
    PYTHON=sys.executable,
    GIT_CONFIG_COUNT="1",
    GIT_CONFIG_KEY_0="safe.directory",
    GIT_CONFIG_VALUE_0=ROOT.as_posix(),
)
started = time.monotonic()
installed = subprocess.run(
    [sys.executable, "tests/v4/composer-project.py", "--php=" + php],
    cwd=ROOT,
    env=env,
    capture_output=True,
    text=True,
    timeout=900,
)
assert installed.returncode == 0, installed.stdout[-6000:] + installed.stderr[-6000:]
print(installed.stdout, flush=True)
base = Path(re.search(r"Private artifacts: (.+)", installed.stdout).group(1).strip())
app = base / "composer-project"
credentials = {
    "name": "Demo administrator",
    "email": "admin@example.test",
    "password": secrets.token_urlsafe(30),
}
secret_file = app / "storage/demo-admin-private.json"
secret_file.write_text(json.dumps(credentials, indent=2) + "\n", encoding="utf-8")
secret_file.chmod(0o600)
sock = socket.socket()
sock.bind(("127.0.0.1", 0))
port = sock.getsockname()[1]
sock.close()
origin = "http://127.0.0.1:" + str(port)
env.update(
    APP_ENV="development",
    APP_URL=origin,
    SQLITE_DATABASE=str(app / "storage/data.sqlite"),
    AUTH_MFA="false",
)
commands = []


def cli(*args, input=None):
    before = time.monotonic()
    p = subprocess.run(
        [php, "corevia", *args],
        cwd=app,
        env=env,
        input=input,
        capture_output=True,
        text=True,
        timeout=60,
    )
    assert p.returncode == 0, (args, p.stdout, p.stderr)
    assert credentials["password"] not in p.stdout + p.stderr
    commands.append(
        {
            "command": "php corevia " + " ".join(args),
            "seconds": round(time.monotonic() - before, 3),
            "exit_code": p.returncode,
        }
    )
    return p.stdout


cli(
    "make:crud",
    "Product",
    "--module=Inventory",
    "--web",
    "--api",
    "--fields=name:string:unique,price:decimal(10,2),active:boolean",
)
cli("migrate", "--module=Inventory")
cli("admin:install", "--credentials-stdin", input=json.dumps(credentials) + "\n")
cli("test:app")
cli("admin:status")
jar = http.cookiejar.CookieJar()
client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
evidence = []


def request(method, path, data=None, status=200, api=False, authenticated=True, csrf=""):
    headers = {"Origin": origin}
    if csrf:
        headers["X-CSRF-Token"] = csrf
    if data is not None:
        if api:
            data = json.dumps(data).encode()
            headers["Content-Type"] = "application/json"
        else:
            data = urllib.parse.urlencode(data).encode()
            headers["Content-Type"] = "application/x-www-form-urlencoded"
    req = urllib.request.Request(origin + path, data=data, headers=headers, method=method)
    try:
        r = (client if authenticated else urllib.request.build_opener()).open(req, timeout=10)
    except urllib.error.HTTPError as e:
        r = e
    body = r.read().decode("utf-8")
    assert r.status == status, (method, path, r.status, body)
    evidence.append({"method": method, "path": path, "status": r.status})
    return body


with (base / "authenticated-demo-http.log").open("wb") as log:
    server = subprocess.Popen(
        [php, "-S", "127.0.0.1:" + str(port), "-t", "public", "public/index.php"],
        cwd=app,
        env=env,
        stdout=log,
        stderr=log,
    )
    try:
        for _ in range(80):
            try:
                urllib.request.urlopen(origin + "/", timeout=0.2)
                break
            except OSError:
                time.sleep(0.1)
        request("GET", "/api/inventory/products", status=403, api=True, authenticated=False)
        login = request("GET", "/admin/login")
        csrf = re.search('name="_token" value="([^"]+)"', login).group(1)
        home = request(
            "POST",
            "/admin/login",
            {"_token": csrf, "email": credentials["email"], "password": credentials["password"]},
        )
        csrf = re.search('name="_token" value="([^"]+)"', home).group(1)
        item = json.loads(
            request(
                "POST",
                "/api/inventory/products",
                {"name": "Demo tea", "price": "12.50", "active": True},
                201,
                True,
                csrf=csrf,
            )
        )["data"]
        first_useful_seconds = round(time.monotonic() - started, 3)
        path = "/api/inventory/products/" + str(item["id"])
        assert json.loads(request("GET", path, api=True))["data"]["name"] == "Demo tea"
        assert (
            json.loads(request("PATCH", path, {"price": "13.00"}, api=True, csrf=csrf))["data"][
                "price"
            ]
            == "13.00"
        )
        assert "Demo tea" in request("GET", "/inventory/products")
        request("DELETE", path, status=204, api=True, csrf=csrf)
        request("GET", path, status=404, api=True)
        # Leave one useful persistent record for the local walkthrough.
        request(
            "POST",
            "/api/inventory/products",
            {"name": "Welcome product", "price": "9.50", "active": True},
            201,
            True,
            csrf=csrf,
        )
        request("POST", "/admin/logout", {"_token": csrf})
        request("GET", "/api/inventory/products", status=403, api=True)
    finally:
        server.terminate()
        server.wait(timeout=10)
report = {
    "passed": True,
    "published": False,
    "app": str(app),
    "commands": commands,
    "http": evidence,
    "first_authenticated_create_seconds": first_useful_seconds,
    "measurement_scope": "Local two-archive Composer validation plus application generation, migrations, admin installation, generated tests, HTTP startup and login; no human typing or public network download.",
    "secret_file": str(secret_file),
    "launch": "php corevia serve",
    "login": "http://127.0.0.1:8081/admin/login",
}
(base / "authenticated-demo-report.json").write_text(
    json.dumps(report, indent=2) + "\n", encoding="utf-8"
)
print(json.dumps(report, indent=2))
