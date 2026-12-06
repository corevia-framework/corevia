"""Native admin CRUD acceptance using fresh, private SQLite/JSON applications."""

from pathlib import Path
import hashlib, http.cookiejar, io, json, os, re, secrets, signal, socket, subprocess, sys, time, urllib.request, urllib.error, urllib.parse, uuid, zipfile

ROOT = Path(__file__).resolve().parents[2]
BASE = ROOT / "storage" / ("admin-crud-" + uuid.uuid4().hex)
BASE.mkdir(parents=True)
PHP = os.environ.get("COREVIA_PHP") or "php"
env = {
    k: v
    for k, v in os.environ.items()
    if not k.startswith(
        ("APP_", "AUTH_", "AI_", "MODEL_", "DB_", "SMTP_", "MAIL_", "COREVIA_", "QUEUE_")
    )
    and k
    not in ["SQLITE_DATABASE", "RUN_STORE", "RUN_DB_CONNECTION", "MONGODB_URI", "MONGODB_DATABASE"]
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
results = []
private = []


def check(ok, message):
    global checks
    if not ok:
        raise AssertionError(message)
    checks += 1


def redacted(text):
    for secret in private:
        text = text.replace(secret, "[redacted]")
    return text


def cli(app, *args, code=0, input=None):
    r = subprocess.run(
        [PHP, "corevia", *args],
        cwd=app,
        env=env,
        input=input,
        capture_output=True,
        text=True,
        timeout=90,
    )
    check(r.returncode == code, "CLI " + args[0] + ": " + redacted(r.stdout + r.stderr)[-2500:])
    check(
        all(secret not in r.stdout + r.stderr for secret in private), "CLI exposed private input."
    )
    return r.stdout


def digest(app, php_only=False):
    return {
        p.relative_to(app).as_posix(): hashlib.sha256(p.read_bytes()).hexdigest()
        for p in app.rglob("*")
        if p.is_file()
        and "storage" not in p.relative_to(app).parts
        and (not php_only or p.suffix == ".php")
    }


def request(client, origin, method, path, data=None, status=200, token="", headers=None):
    h = {"Origin": origin, **(headers or {})}
    if token:
        h["X-CSRF-Token"] = token
    if isinstance(data, dict):
        data = json.dumps(data).encode()
        h["Content-Type"] = "application/json"
    req = urllib.request.Request(origin + path, data=data, headers=h, method=method)
    try:
        r = client.open(req, timeout=20)
    except urllib.error.HTTPError as e:
        r = e
    body = r.read().decode("utf-8")
    check(
        r.status == status,
        "HTTP " + method + " " + path + " returned " + str(r.status) + " " + redacted(body[:400]),
    )
    check(all(secret not in body for secret in private), "Response exposed credentials.")
    return body, r.headers


def client():
    return urllib.request.build_opener(
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
    )


def login(c, origin, email, password):
    body, _ = request(c, origin, "GET", "/admin/login")
    csrf = re.search('name="_token" value="([^"]+)"', body).group(1)
    data = urllib.parse.urlencode({"_token": csrf, "email": email, "password": password}).encode()
    body, _ = request(
        c,
        origin,
        "POST",
        "/admin/login",
        data,
        headers={"Content-Type": "application/x-www-form-urlencoded"},
    )
    check("Dashboard" in body, "Login did not reach admin dashboard.")
    return re.search('name="_token" value="([^"]+)"', body).group(1)


stacks = (
    [os.environ["COREVIA_ADMIN_CRUD_STACK"]]
    if os.environ.get("COREVIA_ADMIN_CRUD_STACK")
    else ["bootstrap", "tailwind"]
)
for stack in stacks:
    app = BASE / stack
    app.mkdir()
    with zipfile.ZipFile(io.BytesIO(wire)) as z:
        z.extractall(app)
    env["SQLITE_DATABASE"] = str(app / "storage/data.sqlite")
    before = digest(app)
    cli(app, "make:crud", "BeforeInstall", "--admin", "--dry-run", code=1)
    check(before == digest(app), "Missing admin wrote source.")
    if stack == "tailwind":
        cli(app, "starter:auth", "--stack=tailwind")
    password = secrets.token_urlsafe(28)
    reader_password = secrets.token_urlsafe(28)
    creator_password = secrets.token_urlsafe(28)
    private = [password, reader_password, creator_password]
    cli(
        app,
        "admin:install",
        "--stack=" + stack,
        "--credentials-stdin",
        input=json.dumps(
            {"name": "Admin tester", "email": "admin@example.test", "password": password}
        )
        + "\n",
    )
    manifest_file = app / "config/scaffolds.json"
    manifest = json.loads(manifest_file.read_text(encoding="utf-8"))
    manifest["modules"]["Admin"].pop("enabled")
    manifest_file.write_text(json.dumps(manifest), encoding="utf-8")
    layout = app / "resources/views/admin/page.php"
    layout.write_text(
        layout.read_text(encoding="utf-8").replace("<?= $admin_resource_menu ?? '' ?>", "")
        + "\n<!-- Application-owned layout retained. -->\n",
        encoding="utf-8",
    )
    layout_hash = hashlib.sha256(layout.read_bytes()).hexdigest()
    component = app / "resources/views/admin/resource.php"
    component.write_text(
        (app / "packages/auth/resources/views/admin/resource.php").read_text(encoding="utf-8")
        + "\n<!-- Application-owned resource component retained. -->\n",
        encoding="utf-8",
    )
    component_hash = hashlib.sha256(component.read_bytes()).hexdigest()

    options = [
        "--admin",
        "--module=Billing",
        "--fields=title:string:unique,amount:decimal(10,2),active:boolean",
        "--menu-label=Billing records",
        "--menu-icon=file",
        "--menu-order=-5",
        "--menu-group=Finance",
    ]
    before = digest(app)
    preview = json.loads(cli(app, "make:crud", "Invoice", *options, "--dry-run"))
    check(preview["preview"] and before == digest(app), "Dry run wrote application files.")
    generated = json.loads(cli(app, "make:crud", "Invoice", *options))
    check(
        not any("generated-" in p or "/layouts/" in p for p in generated["files"]),
        "Admin generated another frontend layout.",
    )
    model = app / "app/Billing/Models/Invoice.php"
    check(model.exists(), "No real resource model.")
    check(
        len(layout.read_text(encoding="utf-8").splitlines()) > 80,
        "Installed admin layout must remain readable multiline source.",
    )
    check(
        len(component.read_text(encoding="utf-8").splitlines()) > 80,
        "Shared admin CRUD component must remain readable multiline source.",
    )
    php_before = digest(app, True)
    cli(
        app,
        "make:crud",
        "Invoice",
        "--admin",
        "--module=Billing",
        "--menu-label=Invoices & billing",
    )
    check(php_before == digest(app, True), "Regeneration modified PHP.")
    cli(app, "make:crud", "Invoice", "--admin", "--module=Billing")
    check(php_before == digest(app, True), "Idempotent generation modified PHP.")
    env["COREVIA_PROFILE"] = "api"
    try:
        cli(app, "make:crud", "Invoice", "--admin", "--module=Billing")
    finally:
        env.pop("COREVIA_PROFILE")
    env["COREVIA_PROFILE"] = "worker"
    try:
        before = digest(app)
        cli(app, "make:crud", "WorkerProfileProbe", "--admin", "--dry-run", code=1)
        check(before == digest(app), "Invalid profile wrote source.")
    finally:
        env.pop("COREVIA_PROFILE")

    manifest_file = app / "config/scaffolds.json"
    saved_manifest = manifest_file.read_bytes()
    manifest = json.loads(saved_manifest)
    php_metadata = app / "app/metadata.php"
    php_metadata.write_bytes((app / "routes/generated/admin.billing.invoices.json").read_bytes())
    manifest["routes"]["admin.billing.invoices"]["file"] = "app/metadata.php"
    manifest_file.write_text(json.dumps(manifest), encoding="utf-8")
    before = digest(app)
    cli(app, "make:crud", "Invoice", "--admin", "--module=Billing", code=1)
    check(before == digest(app), "Regeneration overwrote an app-owned PHP metadata path.")
    manifest_file.write_bytes(saved_manifest)
    php_metadata.unlink()

    for extra in [
        ["--admin-path=users"],
        ["--menu-icon=<svg>"],
        ["--menu-order=99999"],
        ["--fields=other:string"],
        ["--admin-path=renamed"],
        ["--no-routes"],
        ["--stack=bootstrap"],
        ["--menu-group="],
        ["--model", "--no-model"],
    ]:
        before = digest(app)
        cli(app, "make:crud", "Invoice", "--admin", "--module=Billing", *extra, code=1)
        check(before == digest(app), "Failed regeneration modified source.")
    before = digest(app)
    cli(app, "make:crud", "Invoice", "--admin", "--module=Other", "--dry-run", code=1)
    check(before == digest(app), "Collision dry run wrote source.")
    cli(
        app,
        "make:crud",
        "AssetTag",
        "--module=Assets",
        "--web",
        "--api",
        "--fields=name:string:unique,active:boolean",
    )
    controller = app / "app/Assets/Controllers/AssetTagController.php"
    t = controller.read_text(encoding="utf-8")
    i = t.rfind("}")
    t = (
        t[:i]
        + """    public function store(\\Corevia\\Http\\Request $request): \\Corevia\\Http\\Response
    { return parent::store($request)->withHeaders(['X-Business-Logic'=>'preserved']); }
"""
        + t[i:]
    )
    controller.write_text(t, encoding="utf-8")
    policy = app / "app/Assets/Policies/AssetTagPolicy.php"
    policy.write_text(
        policy.read_text(encoding="utf-8").replace(
            "{}",
            """{
 public function allows(\\Corevia\\Http\\Request $r,string $operation,?array $record=null):bool
 { return $r->header('x-business-deny')!=='yes' && parent::allows($r,$operation,$record); }
}""",
        ),
        encoding="utf-8",
    )
    special = controller.with_name("SpecialTagController.php")
    special.write_text(
        controller.read_text(encoding="utf-8").replace(
            "class AssetTagController", "class SpecialTagController"
        ),
        encoding="utf-8",
    )
    middleware = app / "app/Assets/Middleware/BusinessGate.php"
    middleware.parent.mkdir(exist_ok=True)
    middleware.write_text(
        "<?php namespace App\\Assets\\Middleware; final class BusinessGate implements \\Corevia\\Http\\Middleware {public function process(\\Corevia\\Http\\Request $r,callable $next):\\Corevia\\Http\\Response {if($r->header('x-business-bypass')==='yes'){return \\Corevia\\Http\\ApiResponse::data(['business_bypass'=>true]);} return $next($r)->withHeaders(['X-Resource-Middleware'=>'preserved']);}}",
        encoding="utf-8",
    )
    for name in ["assets.asset_tags", "api.assets.asset_tags"]:
        path = app / ("routes/generated/" + name + ".json")
        definition = json.loads(path.read_text(encoding="utf-8"))
        definition["middleware"] = ["App\\Assets\\Middleware\\BusinessGate"]
        if name.startswith("api."):
            definition["controller"] = "App\\Assets\\Controllers\\SpecialTagController"
        path.write_text(json.dumps(definition), encoding="utf-8")
    php_before = digest(app, True)
    migrations = list((app / "app/Assets/database/migrations").glob("*.json"))
    standalone = (app / "routes/generated/assets.asset_tags.json").read_bytes()
    cli(
        app,
        "make:crud",
        "AssetTag",
        "--admin",
        "--module=Assets",
        "--menu-icon=box",
        "--menu-group=Inventory",
        "--menu-order=20",
    )
    check(php_before == digest(app, True), "Existing CRUD integration overwrote business PHP.")
    check(
        standalone == (app / "routes/generated/assets.asset_tags.json").read_bytes()
        and migrations == list((app / "app/Assets/database/migrations").glob("*.json")),
        "Integration changed standalone routes or migrations.",
    )
    cli(app, "make:crud", "AssetTag", "--admin", "--module=Assets", "--menu-order=11")
    check(php_before == digest(app, True), "Admin regeneration rewrote custom PHP or middleware.")
    cli(
        app,
        "make:crud",
        "Device",
        "--admin",
        "--fields=name:string",
        "--admin-path=devices",
        "--menu-group=Equipment",
        "--menu-icon=box",
    )
    foreign = app / "app/Controllers/ProtectedController.php"
    foreign.parent.mkdir(exist_ok=True)
    foreign.write_text("<?php // user-owned controller\n", encoding="utf-8")
    before = digest(app)
    cli(app, "make:crud", "Protected", "--admin", code=1)
    check(before == digest(app), "Collision adopted or changed user-owned PHP.")
    provider = app / "app/SkipCrudRoutes.php"
    provider.write_text(
        "<?php namespace App; final class SkipCrudRoutes implements \\Corevia\\Http\\RouteProvider {public static function register(\\Corevia\\Core\\Corevia $app,\\Corevia\\Http\\Router $router):void {\\Corevia\\Auth\\AdminPanel::register($app,$router,\\Corevia\\Core\\ApplicationFiles::json($app->basePath.'/routes/generated/admin.json'));}}",
        encoding="utf-8",
    )
    saved_manifest = manifest_file.read_bytes()
    manifest = json.loads(saved_manifest)
    manifest["route_provider"] = "App\\SkipCrudRoutes"
    manifest_file.write_text(json.dumps(manifest), encoding="utf-8")
    before = digest(app)
    cli(app, "make:crud", "ProviderProbe", "--admin", code=1)
    check(
        before == digest(app),
        "Runtime verification failure left generated artifacts or changed existing source.",
    )
    manifest_file.write_bytes(saved_manifest)
    cli(app, "migrate", "--module=Billing")
    cli(app, "migrate", "--module=Assets")
    cli(app, "migrate")
    cli(app, "test:app")
    routes = json.loads(cli(app, "route:list"))
    paths = {r["path"] for r in routes}
    check(
        "/admin/invoices" in paths
        and "/admin/api/invoices" in paths
        and "/admin/asset_tags" in paths
        and "/assets/asset_tags" in paths,
        "Incorrect resource route paths.",
    )
    check(
        all(
            "/billing/invoices" not in r["path"] and "/invoices/invoices" not in r["path"]
            for r in routes
        ),
        "Duplicate admin prefixes.",
    )
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        port = s.getsockname()[1]
    origin = "http://127.0.0.1:" + str(port)
    with (BASE / (stack + "-http.log")).open("wb") as log:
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
                    check(server.poll() is None, "Server exited.")
                    time.sleep(0.1)
            else:
                raise AssertionError("HTTP startup failed.")
            anonymous = client()
            body, _ = request(anonymous, origin, "GET", "/admin/invoices")
            check(
                'action="/admin/login"' in body and 'name="password"' in body,
                "Anonymous web resource did not redirect to admin login.",
            )
            request(anonymous, origin, "GET", "/admin/api/invoices", status=403)
            admin = client()
            token = login(admin, origin, "admin@example.test", password)
            body, _ = request(admin, origin, "GET", "/admin/invoices")
            check(
                "Application-owned layout retained." in body
                and "Invoices &amp; billing" in body
                and "data-admin-resource-menu" in body,
                "Admin layout/menu integration missing.",
            )
            check(
                body.count("data-admin-resource-menu") == 1 and "/assets/generated-" not in body,
                "Duplicate menu or standalone theme asset.",
            )
            permissions = json.loads(request(admin, origin, "GET", "/admin/api/permissions")[0])[
                "data"
            ]
            abilities = [
                "admin.resources.billing.invoices." + a
                for a in ["view", "create", "update", "delete"]
            ]
            check(
                all(a in permissions for a in abilities),
                "Resource permissions were not registered.",
            )
            request(
                admin,
                origin,
                "PATCH",
                "/admin/api/settings",
                {
                    "app_name": "Acme Operations",
                    "theme": "rose",
                    "primary": "#9f1239",
                    "secondary": "#1f2937",
                    "layout": "topnav",
                },
                token=token,
            )
            body, _ = request(admin, origin, "GET", "/admin/invoices")
            check(
                "Acme Operations" in body and "admin-layout-topnav" in body,
                "Installed settings not inherited.",
            )
            css, _ = request(admin, origin, "GET", "/admin/assets/admin.css")
            check("#9f1239" in css, "Custom theme not inherited.")
            request(
                admin,
                origin,
                "POST",
                "/admin/api/invoices",
                {"title": "Missing CSRF", "amount": "3", "active": True},
                status=419,
            )
            request(
                admin,
                origin,
                "POST",
                "/admin/api/invoices",
                {"amount": "3", "active": True},
                status=422,
                token=token,
            )
            invoice = json.loads(
                request(
                    admin,
                    origin,
                    "POST",
                    "/admin/api/invoices",
                    {"title": "<img src=x onerror=alert(1)>", "amount": "12.50", "active": True},
                    status=201,
                    token=token,
                )[0]
            )["data"]
            ident = str(invoice["id"])
            body, _ = request(admin, origin, "GET", "/admin/invoices?q=img&per_page=1")
            check(
                "&lt;img src=x" in body
                and "<img src=x" not in body
                and "1 records" in " ".join(body.split()),
                "Listing/search escaping failed.",
            )
            request(
                admin,
                origin,
                "GET",
                "/admin/api/invoices?q=%27%3BDELETE%20FROM%20billing_invoices%3B--",
            )
            body, _ = request(admin, origin, "GET", "/admin/invoices?per_page=101", status=422)
            check(
                "admin-shell" in body and 'role="alert"' in body,
                "Query validation lost admin shell.",
            )
            request(
                admin,
                origin,
                "PATCH",
                "/admin/api/invoices/" + ident,
                {"amount": "15.25"},
                token=token,
            )
            request(
                admin,
                origin,
                "POST",
                "/admin/api/invoices",
                {"title": "other", "amount": "2", "active": True, "roles": ["superadmin"]},
                status=422,
                token=token,
            )
            asset, headers = request(
                admin,
                origin,
                "POST",
                "/admin/api/asset_tags",
                {"name": "Business logic", "active": True},
                status=201,
                token=token,
            )
            check(
                headers["X-Business-Logic"] == "preserved"
                and headers["X-Resource-Middleware"] == "preserved",
                "Custom controller logic or middleware bypassed.",
            )
            request(
                admin,
                origin,
                "POST",
                "/admin/api/devices",
                {"name": "Root-scoped device"},
                status=201,
                token=token,
            )
            request(admin, origin, "GET", "/admin/devices")
            request(admin, origin, "GET", "/assets/asset_tags")
            request(admin, origin, "GET", "/api/assets/asset_tags")

            request(
                admin,
                origin,
                "GET",
                "/admin/api/asset_tags",
                status=403,
                headers={"X-Business-Deny": "yes"},
            )
            body, _ = request(admin, origin, "GET", "/admin/invoices/999999", status=404)
            check("admin-shell" in body, "Not-found lost installed layout.")
            request(
                admin,
                origin,
                "POST",
                "/admin/api/roles",
                {"name": "reader", "permissions": ["admin.dashboard", abilities[0]]},
                token=token,
            )
            request(
                admin,
                origin,
                "POST",
                "/admin/api/roles",
                {"name": "creator", "permissions": ["admin.dashboard", abilities[1]]},
                token=token,
            )
            for email, pw, role in [
                ("reader@example.test", reader_password, "reader"),
                ("creator@example.test", creator_password, "creator"),
            ]:
                cli(
                    app,
                    "admin:user:create",
                    "--roles=" + role,
                    "--credentials-stdin",
                    input=json.dumps({"name": role, "email": email, "password": pw}) + "\n",
                )
            reader = client()
            reader_token = login(reader, origin, "reader@example.test", reader_password)
            body, _ = request(reader, origin, "GET", "/admin/invoices")
            check(
                'href="/admin/invoices"' in body
                and 'href="/admin/asset_tags"' not in body
                and "Create record" not in body
                and "Delete record" not in body
                and ">Edit<" not in body,
                "Permission-aware menu/actions failed.",
            )
            for method, path, data in [
                ("POST", "/admin/api/invoices", {"title": "denied", "amount": "1", "active": True}),
                ("PATCH", "/admin/api/invoices/" + ident, {"amount": "0"}),
                ("DELETE", "/admin/api/invoices/" + ident, None),
            ]:
                request(reader, origin, method, path, data, status=403, token=reader_token)
            request(reader, origin, "GET", "/admin/invoices/create", status=403)
            request(reader, origin, "GET", "/admin/api/asset_tags", status=403)
            request(
                reader,
                origin,
                "GET",
                "/admin/api/asset_tags",
                status=403,
                headers={"X-Business-Bypass": "yes"},
            )

            creator = client()
            creator_token = login(creator, origin, "creator@example.test", creator_password)
            body, _ = request(creator, origin, "GET", "/admin")
            check('href="/admin/invoices"' not in body, "Create-only user saw view menu.")
            request(creator, origin, "GET", "/admin/invoices/create")
            create_form, _ = request(creator, origin, "GET", "/admin/invoices/create")
            creator_csrf = re.search('name="_token" value="([^"]+)"', create_form).group(1)
            created_page, _ = request(
                creator,
                origin,
                "POST",
                "/admin/invoices",
                urllib.parse.urlencode(
                    {
                        "_token": creator_csrf,
                        "title": "Create-only browser form",
                        "amount": "4",
                        "active": "1",
                    }
                ).encode(),
                headers={"Content-Type": "application/x-www-form-urlencoded"},
            )
            check(
                "Create record" in created_page and "Access denied" not in created_page,
                "Create-only web submission redirected to a forbidden view.",
            )

            request(
                creator,
                origin,
                "POST",
                "/admin/api/invoices",
                {"title": "Created with create-only grant", "amount": "1", "active": True},
                status=201,
                token=creator_token,
            )
            request(creator, origin, "GET", "/admin/api/invoices", status=403)
            request(
                admin,
                origin,
                "POST",
                "/admin/api/roles",
                {"name": "reader", "permissions": ["admin.dashboard", abilities[0], abilities[2]]},
                token=token,
            )
            request(reader, origin, "GET", "/admin/invoices/" + ident + "/edit")
            request(
                reader,
                origin,
                "PATCH",
                "/admin/api/invoices/" + ident,
                {"amount": "20"},
                token=reader_token,
            )
            request(
                reader,
                origin,
                "DELETE",
                "/admin/api/invoices/" + ident,
                status=403,
                token=reader_token,
            )
            body, _ = request(admin, origin, "GET", "/admin/invoices/create")
            csrf = re.search('name="_token" value="([^"]+)"', body).group(1)
            request(
                admin,
                origin,
                "POST",
                "/admin/invoices",
                urllib.parse.urlencode(
                    {"_token": csrf, "title": "Web form", "amount": "2.50", "active": "1"}
                ).encode(),
                headers={"Content-Type": "application/x-www-form-urlencoded"},
            )
            request(
                admin,
                origin,
                "POST",
                "/admin/invoices",
                urllib.parse.urlencode({"_token": csrf, "amount": "2.50", "active": "1"}).encode(),
                status=422,
                headers={"Content-Type": "application/x-www-form-urlencoded"},
            )
            manifest_path = app / "config/scaffolds.json"
            manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
            manifest["modules"]["Billing"]["enabled"] = False
            manifest_path.write_text(json.dumps(manifest), encoding="utf-8")
            body, _ = request(admin, origin, "GET", "/admin")
            check(
                'href="/admin/invoices"' not in body and 'href="/admin/asset_tags"' in body,
                "Disabled module remained visible.",
            )
            request(admin, origin, "GET", "/admin/invoices", status=404)
            request(admin, origin, "GET", "/admin/api/invoices", status=404)
            manifest["modules"]["Billing"]["enabled"] = True
            manifest_path.write_text(json.dumps(manifest), encoding="utf-8")
            request(admin, origin, "GET", "/admin/invoices")
            if os.environ.get("COREVIA_PLAYWRIGHT"):
                browser = subprocess.run(
                    ["node", str(ROOT / "tests/v403/admin-crud-browser.cjs")],
                    env={
                        **env,
                        "APP_URL": origin,
                        "COREVIA_PLAYWRIGHT": os.environ["COREVIA_PLAYWRIGHT"],
                        "ADMIN_TEST_SECRET": password,
                        "ADMIN_CRUD_SCREENSHOTS": str(BASE / (stack + "-screens")),
                    },
                    capture_output=True,
                    text=True,
                    timeout=240,
                )
                check(
                    browser.returncode == 0,
                    "Browser acceptance: " + redacted(browser.stdout + browser.stderr)[-4000:],
                )
            request(
                admin, origin, "DELETE", "/admin/api/invoices/" + ident, status=204, token=token
            )
            manifest["modules"]["Admin"]["enabled"] = False
            manifest_path.write_text(json.dumps(manifest), encoding="utf-8")
            before = digest(app)
            cli(app, "make:crud", "DisabledPanelProbe", "--admin", "--dry-run", code=1)
            check(before == digest(app), "Disabled admin owner generation wrote files.")
            request(admin, origin, "GET", "/admin/invoices", status=404)
            check(
                hashlib.sha256(layout.read_bytes()).hexdigest() == layout_hash,
                "Runtime overwrote custom admin PHP.",
            )
            check(
                hashlib.sha256(component.read_bytes()).hexdigest() == component_hash,
                "Runtime overwrote custom admin resource component.",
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
    results.append(
        {
            "stack": stack,
            "identity": "json" if stack == "tailwind" else "sql",
            "passed": True,
            "browser": bool(os.environ.get("COREVIA_PLAYWRIGHT")),
        }
    )
report = {
    "passed": True,
    "checks": checks,
    "source_tree": tree,
    "fixtures": results,
    "artifacts": str(BASE),
}
(BASE / "report.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
print(json.dumps(report), flush=True)
