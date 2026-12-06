"""One-invocation admin installation and real authenticated HTTP operations."""

import http.cookiejar, json, os, shutil, socket, subprocess, time, urllib.request, urllib.error, urllib.parse, uuid, re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
BASE = ROOT / "storage" / ("v402-admin-" + uuid.uuid4().hex)
APP = BASE / "app"
APP.mkdir(parents=True)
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
env["APP_ENV"] = "development"
sock = socket.socket()
sock.bind(("127.0.0.1", 0))
port = sock.getsockname()[1]
sock.close()
env["APP_URL"] = "http://127.0.0.1:" + str(port)
env["SQLITE_DATABASE"] = str(APP / "storage/data.sqlite")
stack = os.environ.get("COREVIA_ADMIN_STACK", "bootstrap")
legacy = os.environ.get("COREVIA_ADMIN_LEGACY") == "1"
env["AUTH_MFA"] = "false"
secret = "Generated-test-" + uuid.uuid4().hex
credentials = {"name": "Test administrator", "email": "admin@example.test", "password": secret}
checks = 0


def cli(*args, good=True, input=None):
    global checks
    p = subprocess.run(
        [php, "corevia", *args],
        cwd=APP,
        env=env,
        input=input,
        capture_output=True,
        text=True,
        timeout=30,
    )
    assert (p.returncode == 0) == good, (args, p.stdout, p.stderr)
    assert secret not in p.stdout + p.stderr
    checks += 1
    return p.stdout


if legacy:
    cli("starter:auth", "--stack=" + stack)
    legacy_config = (APP / "config/auth.php").read_bytes()
    provision = APP / "legacy-provision.php"
    provision.write_text(
        """<?php
require __DIR__.'/autoload.php';
$settings=require __DIR__.'/config/auth.php';
$store=\\Corevia\\Auth\\AuthStores::configured($settings);
$input=json_decode(stream_get_contents(STDIN),true,8,JSON_THROW_ON_ERROR);
$user=$store->createUser($input['email'],$input['name'],\\Corevia\\Auth\\AuthService::passwordHash($input['password'],$input['password']));
(new \\Corevia\\Auth\\Gate($store,$settings['roles']))->assign($user['id'],['editor']);
$store->createUser('legacy-other@example.test','Existing customer',$user['password_hash']);
""",
        encoding="utf-8",
    )
    provisioned = subprocess.run(
        [php, str(provision)],
        cwd=APP,
        env=env,
        input=json.dumps(credentials),
        capture_output=True,
        text=True,
        timeout=30,
    )
    assert provisioned.returncode == 0, provisioned.stderr
    provision.unlink()

assert not json.loads(cli("admin:status"))["installed"]
before = {str(p.relative_to(APP)): p.read_bytes() for p in APP.rglob("*") if p.is_file()}
cli("admin:install", "--dry-run")
for theme in [
    "teal",
    "blue",
    "dark",
    "emerald",
    "violet",
    "rose",
    "amber",
    "slate",
    "ocean",
    "midnight",
]:
    cli("admin:install", "--theme=" + theme, "--dry-run")
cli("admin:install", "--theme=unknown", "--dry-run", good=False)
assert before == {str(p.relative_to(APP)): p.read_bytes() for p in APP.rglob("*") if p.is_file()}
assert not (APP / "app/Admin").exists()
cli("admin:install", "--stack=react", "--dry-run", good=False)
initial_theme = os.environ.get("COREVIA_ADMIN_THEME", "teal")
initial_colors = (
    []
    if os.environ.get("COREVIA_ADMIN_THEME")
    else ["--primary-color=#0f766e", "--secondary-color=#263238"]
)
report = json.loads(
    cli(
        "admin:install",
        "--stack=" + stack,
        "--layout=sidebar",
        "--theme=" + initial_theme,
        *initial_colors,
        "--credentials-stdin",
        input=json.dumps(credentials) + "\n",
    )
)
assert report["installed"] and report["schema_applied"]
if legacy:
    assert (APP / "config/auth.php").read_bytes() == legacy_config
assert json.loads(cli("admin:status"))["installed"]
assert json.loads(cli("admin:install"))["already_installed"]
receipt_path = APP / "storage/admin-installation.json"
receipt = json.loads(receipt_path.read_text())
receipt["stage"] = "account_created"
receipt_path.write_text(json.dumps(receipt), encoding="utf-8")
assert json.loads(
    cli(
        "admin:install",
        "--stack=" + stack,
        "--credentials-stdin",
        input=json.dumps(credentials) + "\n",
    )
)["installed"]
owned_file = APP / "resources/views/admin/page.php"
original = owned_file.read_bytes()
owned_file.write_bytes(original + b"\n<!-- application edit -->\n")
cli("admin:install", good=False)
assert owned_file.read_bytes().endswith(b"<!-- application edit -->\n")
owned_file.write_bytes(original)

cli("route:list", "--module=admin")
log = open(BASE / "http.log", "w", encoding="utf-8")
server = subprocess.Popen(
    [php, "-S", "127.0.0.1:" + str(port), "-t", "public", "public/index.php"],
    cwd=APP,
    env=env,
    stdout=log,
    stderr=log,
)
jar = http.cookiejar.CookieJar()
client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
token = ""


def request(method, path, data=None, status=200, api=False, other=None):
    global checks
    headers = {"X-CSRF-Token": token} if api else {}
    if data is not None:
        if api:
            data = json.dumps(data).encode()
            headers = {"Content-Type": "application/json", "X-CSRF-Token": token}
        else:
            data = urllib.parse.urlencode(data, doseq=True).encode()
            headers = {"Content-Type": "application/x-www-form-urlencoded"}
    req = urllib.request.Request(env["APP_URL"] + path, data=data, headers=headers, method=method)
    try:
        r = (other or client).open(req, timeout=10)
    except urllib.error.HTTPError as e:
        r = e
    body = r.read().decode()
    assert r.status == status, (method, path, r.status, body, (BASE / "http.log").read_text())
    assert secret not in body
    checks += 1
    return body


try:
    for i in range(40):
        try:
            urllib.request.urlopen(env["APP_URL"], timeout=0.3)
            break
        except Exception:
            time.sleep(0.1)
    page = request("GET", "/admin/login")
    token = re.search('name="_token" value="([^"]+)"', page).group(1)
    page = request(
        "POST", "/admin/login", {"_token": token, "email": credentials["email"], "password": secret}
    )
    assert "Dashboard" in page and "Active users" in page
    token = re.search('name="_token" value="([^"]+)"', page).group(1)
    request("GET", "/admin/assets/admin.css")
    request("GET", "/admin/assets/framework.css")
    for path in [
        "/admin/users",
        "/admin/users/create",
        "/admin/roles",
        "/admin/permissions",
        "/admin/settings",
        "/admin/audit",
        "/admin/profile",
    ]:
        request("GET", path)
    request("POST", "/admin/users", {"name": "Missing CSRF"}, 419)
    request(
        "POST",
        "/admin/api/roles",
        {"name": "viewer", "permissions": ["admin.dashboard", "admin.profile", "admin.users.read"]},
        api=True,
    )
    viewer_password = "Viewer-test-" + uuid.uuid4().hex
    request(
        "POST",
        "/admin/api/users",
        {"name": ["Invalid"], "email": "bad@example.test", "password": "Never-test-password"},
        422,
        True,
    )
    user = json.loads(
        request(
            "POST",
            "/admin/api/users",
            {
                "name": "Viewer",
                "email": "viewer@example.test",
                "password": viewer_password,
                "roles": ["viewer"],
                "active": True,
            },
            201,
            True,
        )
    )["data"]
    assert user["roles"] == ["viewer"]
    viewer = urllib.request.build_opener(
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
    )
    viewer_page = request("GET", "/admin/login", other=viewer)
    viewer_token = re.search('name="_token" value="([^"]+)"', viewer_page).group(1)
    viewer_page = request(
        "POST",
        "/admin/login",
        {"_token": viewer_token, "email": "viewer@example.test", "password": viewer_password},
        other=viewer,
    )
    viewer_token = re.search('name="_token" value="([^"]+)"', viewer_page).group(1)
    request("GET", "/admin/users", other=viewer)
    request("GET", "/admin/settings", status=403, other=viewer)
    request(
        "POST", "/admin/users", {"_token": viewer_token, "name": "Unauthorized"}, 403, other=viewer
    )
    request("GET", "/admin/roles", status=403, other=viewer)
    for method, path in [
        ("GET", "/admin/api/roles"),
        ("GET", "/admin/api/permissions"),
        ("GET", "/admin/api/settings"),
        ("GET", "/admin/api/audit"),
        ("POST", "/admin/api/roles"),
        ("PATCH", "/admin/api/settings"),
        ("POST", "/admin/settings/logo"),
    ]:
        request(
            method, path, {"_token": viewer_token} if method != "GET" else None, 403, other=viewer
        )

    page = request("GET", "/admin")
    assert ("3</p>" if legacy else "2</p>") in page
    request("GET", "/admin/api/users?q=viewer", api=True)
    request(
        "PATCH",
        "/admin/api/users/" + user["id"],
        {"name": "Changed viewer", "active": False, "roles": ["viewer"]},
        api=True,
    )
    saved = json.loads(request("GET", "/admin/api/users/" + user["id"], api=True))["data"]
    assert saved["name"] == "Changed viewer" and not saved["active"]
    request("GET", "/admin/api/users", status=403, api=True, other=viewer)

    request(
        "PATCH", "/admin/api/users/" + user["id"], {"active": True, "roles": ["viewer"]}, api=True
    )
    request(
        "POST",
        "/admin/api/roles",
        {
            "name": "maintainer",
            "permissions": [
                "admin.dashboard",
                "admin.profile",
                "admin.users.read",
                "admin.users.write",
            ],
        },
        api=True,
    )
    request("PATCH", "/admin/api/users/" + user["id"], {"roles": ["maintainer"]}, api=True)
    viewer_page = request("GET", "/admin/login", other=viewer)
    viewer_token = re.search('name="_token" value="([^"]+)"', viewer_page).group(1)
    viewer_page = request(
        "POST",
        "/admin/login",
        {"_token": viewer_token, "email": "viewer@example.test", "password": viewer_password},
        other=viewer,
    )
    viewer_token = re.search('name="_token" value="([^"]+)"', viewer_page).group(1)
    admin_id = json.loads(request("GET", "/admin/api/users?q=admin", api=True))["data"][0]["id"]
    request("DELETE", "/admin/api/users/" + admin_id, {"_token": viewer_token}, 409, other=viewer)
    request(
        "POST",
        "/admin/api/users",
        {
            "_token": viewer_token,
            "name": "Escalation",
            "email": "escalation@example.test",
            "password": "Not-a-production-password",
            "roles[]": ["superadmin"],
        },
        403,
        other=viewer,
    )

    admin = json.loads(request("GET", "/admin/api/users", api=True))["data"][0]
    request("DELETE", "/admin/api/users/" + admin["id"], status=409, api=True)
    (
        request("POST", "/admin/api/roles", {"name": "editor", "permissions": []}, 422, True)
        if legacy
        else None
    )
    request("POST", "/admin/api/roles", {"name": "root", "permissions": ["*"]}, 422, True)
    request(
        "PATCH",
        "/admin/api/settings",
        {
            "theme": "dark",
            "layout": "topnav",
            "primary": "#334455",
            "app_name": "<script>bad</script>",
        },
        api=True,
    )
    page = request("GET", "/admin/settings")
    assert "&lt;script&gt;bad&lt;/script&gt;" in page and "<script>bad</script>" not in page
    css = request("GET", "/admin/assets/admin.css")
    assert "#334455" in css and "#0f172a" in css
    request("GET", "/admin/api/audit", api=True)
    request("DELETE", "/admin/api/users/" + user["id"], status=204, api=True)
    request("DELETE", "/admin/api/roles/viewer", status=204, api=True)
    request("DELETE", "/admin/api/roles/maintainer", status=204, api=True)
    if os.environ.get("COREVIA_PLAYWRIGHT"):
        request(
            "PATCH",
            "/admin/api/settings",
            {
                "app_name": "Corevia Admin",
                "primary": "#0f766e",
                "theme": "teal",
                "layout": "sidebar",
            },
            api=True,
        )
        browser_env = {
            **env,
            "COREVIA_PLAYWRIGHT": os.environ["COREVIA_PLAYWRIGHT"],
            "ADMIN_TEST_SECRET": secret,
            "ADMIN_EVIDENCE_DIR": str(BASE / "evidence"),
        }
        browser = subprocess.run(
            ["node", str(ROOT / "tests/v402/admin-browser.cjs")],
            env=browser_env,
            capture_output=True,
            text=True,
            timeout=90,
        )
        assert browser.returncode == 0, (browser.stdout, browser.stderr)
        print(browser.stdout)
    import copy

    stale_jar = http.cookiejar.CookieJar()
    for cookie in jar:
        stale_jar.set_cookie(copy.copy(cookie))
    stale = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(stale_jar))
    new_secret = "Changed-test-" + uuid.uuid4().hex
    profile = request(
        "POST",
        "/admin/profile",
        {
            "_token": token,
            "name": "Updated administrator",
            "current_password": secret,
            "password": new_secret,
            "password_confirmation": new_secret,
        },
    )
    assert "Updated administrator" in profile and "Record updated." in profile
    secret = new_secret
    token = re.search('name="_token" value="([^"]+)"', profile).group(1)
    request("GET", "/admin/api/users", status=403, api=True, other=stale)
    logged_out = request("POST", "/admin/logout", {"_token": token})
    token = re.search('name="_token" value="([^"]+)"', logged_out).group(1)
    request("GET", "/admin/api/users", status=403, api=True)
    for method, path in [
        ("GET", "/admin/api/users/missing"),
        ("GET", "/admin/api/roles"),
        ("GET", "/admin/api/permissions"),
        ("GET", "/admin/api/settings"),
        ("GET", "/admin/api/audit"),
        ("POST", "/admin/api/users"),
        ("PATCH", "/admin/api/users/missing"),
        ("DELETE", "/admin/api/users/missing"),
        ("POST", "/admin/api/roles"),
        ("DELETE", "/admin/api/roles/missing"),
        ("PATCH", "/admin/api/settings"),
    ]:
        request(method, path, {} if method != "GET" else None, 403, True)
    assert secret not in (BASE / "http.log").read_text()
    print(json.dumps({"passed": True, "checks": checks, "fixture": str(APP), "installer": report}))
finally:
    server.terminate()
    server.wait(timeout=10)
    log.close()

from support import cleanup

print(json.dumps({"fixtures_removed": cleanup(ROOT, BASE)}))
