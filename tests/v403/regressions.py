"""Disposable CLI/HTTP regression: no user applications, external providers or production services."""

from pathlib import Path
import http.cookiejar, io, json, os, re, secrets, shutil, signal, socket, subprocess, sys, time, urllib.request, urllib.error, urllib.parse, uuid, zipfile

ROOT = Path(__file__).resolve().parents[2]
BASE = ROOT / "storage" / ("v403-regressions-" + uuid.uuid4().hex)
BASE.mkdir(parents=True)
PHP = os.environ.get("COREVIA_PHP") or shutil.which("php")
env = {
    k: v
    for k, v in os.environ.items()
    if not k.startswith(("APP_", "AUTH_", "AI_", "MODEL_", "DB_", "SMTP_", "MAIL_", "COREVIA_"))
}
env.update(APP_ENV="development", AUTH_MFA="false", PYTHON=sys.executable)
git = ["git", "-c", "safe.directory=" + ROOT.as_posix()]
tree = subprocess.check_output(git + ["write-tree"], cwd=ROOT, text=True).strip()
wire = subprocess.check_output(
    git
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
checks = 0
rows = []


def redact(text):
    for marker in secrets_in_use:
        text = text.replace(marker, "[redacted]")
    return text


def checked(ok, message):
    global checks
    if not ok:
        raise AssertionError(message)
    checks += 1


def cli(app, *args, input=None, code=0):
    r = subprocess.run(
        [PHP, "corevia", *args],
        cwd=app,
        env=env,
        input=input,
        capture_output=True,
        text=True,
        timeout=90,
    )
    checked(
        r.returncode == code,
        "CLI "
        + args[0]
        + " returned "
        + str(r.returncode)
        + " "
        + redact(r.stdout + r.stderr)[-1500:],
    )
    for marker in secrets_in_use:
        checked(marker not in r.stdout + r.stderr, "CLI leaked private fixture material.")
    return r.stdout, r.stderr


def request(client, origin, method, path, data=None, status=200, headers=None):
    hdr = {"Origin": origin, **(headers or {})}
    if data is not None:
        if isinstance(data, dict):
            data = urllib.parse.urlencode(data, doseq=True).encode()
            hdr.setdefault("Content-Type", "application/x-www-form-urlencoded")
    req = urllib.request.Request(origin + path, data=data, headers=hdr, method=method)
    try:
        r = client.open(req, timeout=15)
    except urllib.error.HTTPError as error:
        r = error
    body = r.read().decode("utf-8")
    checked(
        r.status == status,
        "HTTP " + method + " " + path + " returned " + str(r.status) + " " + redact(body[:200]),
    )
    for marker in secrets_in_use:
        checked(marker not in body, "HTTP leaked private fixture material.")
    return body, r.headers


def login(client, origin, email, password):
    body, _ = request(client, origin, "GET", "/admin/login")
    token = re.search('name="_token" value="([^"]+)"', body).group(1)
    body, _ = request(
        client,
        origin,
        "POST",
        "/admin/login",
        {"_token": token, "email": email, "password": password},
    )
    checked("Dashboard" in body, "Admin login failed with current credentials.")
    return re.search('name="_token" value="([^"]+)"', body).group(1)


def api(client, origin, method, path, payload=None, status=200, token=""):
    return request(
        client,
        origin,
        method,
        path,
        json.dumps(payload).encode() if payload is not None else None,
        status,
        {"Content-Type": "application/json", "X-CSRF-Token": token},
    )


secrets_in_use = []
for identity in ["sqlite", "json"]:
    app = BASE / identity
    app.mkdir()
    with zipfile.ZipFile(io.BytesIO(wire)) as archive:
        for entry in archive.infolist():
            checked(
                not Path(entry.filename).is_absolute() and ".." not in Path(entry.filename).parts,
                "Unsafe indexed fixture path.",
            )
        archive.extractall(app)
    (app / "storage").mkdir(exist_ok=True)
    cli(app, "admin:user:list", code=1)
    checked(
        not (app / "storage/admin/metadata.sqlite").exists(),
        "User command created an unowned database.",
    )
    if identity == "json":
        cli(app, "starter:auth", "--stack=bootstrap")
    password = secrets.token_urlsafe(24)
    new_password = secrets.token_urlsafe(24)
    viewer_password = secrets.token_urlsafe(24)
    secrets_in_use = [password, new_password, viewer_password]
    credentials = (
        json.dumps(
            {
                "name": "Regression administrator",
                "email": "admin@example.test",
                "password": password,
            }
        )
        + "\n"
    )
    stack = "bootstrap" if identity == "sqlite" else "tailwind"
    stdout, _ = cli(
        app, "admin:install", "--stack=" + stack, "--credentials-stdin", input=credentials
    )
    installed = json.loads(stdout)
    checked(
        installed["installed"] and installed["credentials_in_output"] is False,
        "Admin installation failed.",
    )
    checked(
        installed["login_url"]
        == ("http://localhost:8081" if identity == "sqlite" else "http://127.0.0.1:8081")
        + "/admin/login",
        "Installer URL must match the retained auth configuration before serve derives its child origin.",
    )
    cli(
        app, "admin:install"
    )  # Completed installs must not block on private input or replace accounts.
    cli(
        app, "admin:user:create", "--roles=superadmin", code=1
    )  # Non-TTY never falls back to echoed secrets.
    cli(app, "admin:user:status", "--email=missing@example.test", code=1)
    cli(
        app,
        "admin:user:reset-password",
        "--email=admin@example.test",
        "--password=SHOULD_NOT_ECHO",
        code=1,
    )
    _, error = cli(app, "make:controller", "Existing", "--unknown", code=1)
    checked("Unknown option" in error, "Unknown CLI option accepted.")
    route_text, _ = cli(app, "route:list")
    routes = json.loads(route_text)
    checked(
        routes and all(isinstance(row["handler"], str) and row["handler"] for row in routes),
        "Empty route handler metadata.",
    )
    status = json.loads(cli(app, "admin:user:status", "--email=admin@example.test")[0])
    checked(
        status["admin_member"] and status["active"] and status["roles"] == ["superadmin"],
        "Incorrect admin status.",
    )
    # Doctor must reject invalid origins without echoing embedded credentials.
    dirty = {**env, "APP_URL": "https://private:PRIVATE_URL_PASSWORD@example.test"}
    r = subprocess.run(
        [PHP, "corevia", "doctor"], cwd=app, env=dirty, capture_output=True, text=True, timeout=30
    )
    checked(
        r.returncode == 1 and "PRIVATE_URL_PASSWORD" not in r.stdout + r.stderr,
        "Doctor failed to reject/redact malformed URL.",
    )
    sock = socket.socket()
    sock.bind(("127.0.0.1", 0))
    port = sock.getsockname()[1]
    sock.close()
    origin = "http://127.0.0.1:" + str(port)
    with (BASE / (identity + "-http.log")).open("wb") as log:
        server = subprocess.Popen(
            [PHP, "corevia", "serve", "--host=127.0.0.1", "--port=" + str(port)],
            cwd=app,
            env=env,
            stdout=log,
            stderr=log,
            start_new_session=os.name != "nt",
        )
        try:
            for _ in range(100):
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=0.2):
                        break
                except OSError:
                    if server.poll() is not None:
                        raise AssertionError("Serve exited before binding.")
                    time.sleep(0.1)
            else:
                raise AssertionError("Unconfigured-APP_URL serve startup failed.")
            client = urllib.request.build_opener(
                urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
            )
            page, _ = request(client, origin, "GET", "/admin/login")
            token = re.search('name="_token" value="([^"]+)"', page).group(1)
            request(
                client,
                origin,
                "POST",
                "/admin/login",
                {"_token": token, "email": "admin@example.test", "password": password},
                403,
                {
                    "Origin": "https://wrong.example",
                    "Host": "evil.example",
                    "X-Forwarded-Host": "wrong.example",
                },
            )
            rejected, _ = request(
                client,
                origin,
                "POST",
                "/admin/login",
                {"email": "admin@example.test", "password": password},
                419,
            )
            checked(
                'href="/admin/login"' in rejected and 'href="/login"' not in rejected,
                "Incorrect CSRF recovery link.",
            )
            request(
                client,
                origin,
                "POST",
                "/admin/login",
                {
                    "_token": token,
                    "email": "admin@example.test",
                    "password": "Invalid-fixture-password",
                },
                401,
            )
            token = login(client, origin, "admin@example.test", password)
            api(
                client,
                origin,
                "POST",
                "/admin/api/roles",
                {
                    "name": "viewer",
                    "permissions": ["admin.dashboard", "admin.profile", "admin.users.read"],
                },
                token=token,
            )
            created = json.loads(
                cli(
                    app,
                    "admin:user:create",
                    "--roles=viewer",
                    "--credentials-stdin",
                    input=json.dumps(
                        {
                            "name": "Viewer",
                            "email": "viewer@example.test",
                            "password": viewer_password,
                        }
                    )
                    + "\n",
                )[0]
            )
            checked(created["active"] and created["roles"] == ["viewer"], "CLI account not active.")
            cli(
                app,
                "admin:user:create",
                "--roles=viewer",
                "--credentials-stdin",
                input=json.dumps(
                    {
                        "name": "Duplicate",
                        "email": "viewer@example.test",
                        "password": viewer_password,
                    }
                )
                + "\n",
                code=1,
            )
            listing = json.loads(cli(app, "admin:user:list", "--per-page=1")[0])
            checked(
                listing["per_page"] == 1 and listing["total"] == 2, "CLI pagination is incorrect."
            )
            cli(app, "admin:user:list", "--per-page=101", code=1)
            api(
                client,
                origin,
                "PATCH",
                "/admin/api/users/" + created["id"],
                {"active": False},
                token=token,
            )
            unlocked = json.loads(cli(app, "admin:user:unlock", "--email=viewer@example.test")[0])
            checked(
                unlocked["unlocked"] and unlocked["email_throttle_cleared"],
                "Unlock did not clear account/email throttle.",
            )
            viewer = urllib.request.build_opener(
                urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
            )
            viewer_token = login(viewer, origin, "viewer@example.test", viewer_password)
            api(viewer, origin, "GET", "/admin/api/settings", status=403, token=viewer_token)
            request(viewer, origin, "POST", "/admin/logout", {"_token": viewer_token})
            api(viewer, origin, "GET", "/admin/api/users", status=403)
            if os.environ.get("COREVIA_PLAYWRIGHT"):
                child = {
                    **env,
                    "APP_URL": origin,
                    "COREVIA_PLAYWRIGHT": os.environ["COREVIA_PLAYWRIGHT"],
                    "ADMIN_TEST_SECRET": password,
                    "ADMIN_EVIDENCE_DIR": str(BASE / (identity + "-screens")),
                }
                browser = subprocess.run(
                    ["node", str(ROOT / "tests/v403/admin-browser.cjs")],
                    cwd=ROOT,
                    env=child,
                    capture_output=True,
                    text=True,
                    timeout=240,
                )
                checked(
                    browser.returncode == 0,
                    "Admin UI regression failed: " + redact(browser.stdout + browser.stderr),
                )
            reset = json.loads(
                cli(
                    app,
                    "admin:user:reset-password",
                    "--email=admin@example.test",
                    "--credentials-stdin",
                    input=json.dumps({"password": new_password}) + "\n",
                )[0]
            )
            checked(reset["sessions_revoked"], "Password reset failed to revoke sessions.")
            api(client, origin, "GET", "/admin/api/users", status=403)
            token = login(client, origin, "admin@example.test", new_password)
            request(client, origin, "POST", "/admin/logout", {"_token": token})
            api(client, origin, "GET", "/admin/api/users", status=403)
            # Invalid proxy configuration is diagnosed; it cannot enable wildcard trust.
            bad = {**env, "COREVIA_TRUSTED_PROXIES": "*"}
            r = subprocess.run(
                [PHP, "corevia", "doctor"],
                cwd=app,
                env=bad,
                capture_output=True,
                text=True,
                timeout=30,
            )
            checked(
                r.returncode == 1 and "wildcard" in r.stdout + r.stderr,
                "Doctor accepted unsafe proxy trust.",
            )
            if identity == "sqlite":
                # Exercise the actual sample bootstrap/health route with a failing disposable module.
                module = app / "app/Orders/OrdersModule.php"
                source = module.read_text(encoding="utf-8")
                source, count = re.subn(
                    r"(public function register\(ModuleContext \$context\): void\s*\{)",
                    r"\1\n        throw new \\RuntimeException('PRIVATE_HEALTH_FAILURE');",
                    source,
                    count=1,
                )
                checked(count == 1, "Could not prepare the module failure fixture.")
                module.write_text(source, encoding="utf-8")
                health, _ = request(client, origin, "GET", "/health")
                checked(
                    "PRIVATE_HEALTH_FAILURE" not in health and "failed" in health,
                    "Public health exposed module registration details.",
                )

        finally:
            if os.name == "nt":
                subprocess.run(
                    ["taskkill", "/PID", str(server.pid), "/T", "/F"], capture_output=True
                )
            else:
                try:
                    os.killpg(server.pid, signal.SIGTERM)
                except ProcessLookupError:
                    pass
            server.wait(timeout=20)
    rows.append(
        {
            "identity": identity,
            "stack": stack,
            "passed": True,
            "browser": bool(os.environ.get("COREVIA_PLAYWRIGHT")),
        }
    )
report = {
    "passed": True,
    "checks": checks,
    "fixtures": rows,
    "source_tree": tree,
    "artifacts": str(BASE),
}
(BASE / "report.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
print(json.dumps(report), flush=True)
