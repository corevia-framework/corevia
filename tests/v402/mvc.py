"""Actual generated app, CLI and HTTP CRUD acceptance; no live services."""

import re, json, os, shutil, socket, subprocess, sys, time, urllib.request, urllib.error, http.cookiejar, uuid
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
BASE = ROOT / "storage" / ("v402-mvc-" + uuid.uuid4().hex)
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
env.update(APP_ENV="development", SQLITE_DATABASE=str(APP / "storage/data.sqlite"))
checks = 0


def cli(*args, good=True):
    global checks
    p = subprocess.run(
        [php, "corevia", *args], cwd=APP, env=env, capture_output=True, text=True, timeout=30
    )
    assert (p.returncode == 0) == good, (args, p.stdout, p.stderr)
    checks += 1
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
index_source = (APP / "resources/views/modules/inventory/products/index.php").read_text(
    encoding="utf-8"
)
assert len(index_source.splitlines()) > 25, "Generated listing must use readable multiline HTML."
assert "\n    <h1>" in index_source, "Generated view must indent nested HTML."
checks += 2
cli("make:crud", "Product", "--module=Inventory", good=False)
cli("route:list")
cli("make:module", "ManualInventory")
cli(
    "make:model",
    "Product",
    "--module=ManualInventory",
    "--table=manual_products",
    "--migration",
    "--fields=name:string,price:decimal(10,2),active:boolean",
)
cli(
    "make:controller",
    "ProductController",
    "--resource",
    "--model=Product",
    "--module=ManualInventory",
)
cli("make:request", "StoreProductRequest", "--module=ManualInventory")
cli("make:middleware", "CheckPermission", "--module=ManualInventory")
cli("make:layout", "Dashboard", "--preset=sidebar", "--stack=bootstrap")
cli("make:view", "products/index", "--module=ManualInventory", "--layout=Dashboard")
cli("make:route", "products", "--resource=Product", "--module=ManualInventory")
cli("migrate")
cli("make:crud", "AuditEntry", "--api", "--timestamps", "--fields=message:string")
cli("migrate")
cli("test:app")
cli("seed:run", "inventory.product_seeder")
cli(
    "make:crud",
    "PreviewItem",
    "--model",
    "--controller",
    "--requests",
    "--migration",
    "--views",
    "--routes",
    "--tests",
    "--dry-run",
)
cli("make:crud", "MissingModel", "--no-model", "--dry-run", good=False)
cli("make:crud", "NoForms", "--web", "--no-views", "--dry-run", good=False)
cli("make:crud", "ConflictControls", "--model", "--no-model", "--dry-run", good=False)


for kind, name in [
    ("controller", "HealthController"),
    ("model", "Article"),
    ("view", "articles/index"),
    ("layout", "SiteLayout"),
    ("request", "StoreArticleRequest"),
    ("middleware", "CheckPermission"),
    ("route", "probe"),
    ("service", "ArticleService"),
    ("job", "SyncArticles"),
    ("command", "ImportArticles"),
    ("test", "ArticleTest"),
    ("seeder", "ArticleSeeder"),
    ("factory", "ArticleFactory"),
    ("policy", "ArticlePolicy"),
    ("resource", "ArticleResource"),
    ("component", "card"),
]:
    opts = ["--controller=HealthController"] if kind == "route" else []
    cli("make:" + kind, name, *opts)
    cli("help", "make:" + kind)
cli("import:articles", "example", "--limit=3")
cli("make:migration", "CreateArticlesTable")
cli("migrate")
cli("seed:run", "article_seeder")
cli("test:app")
helper = APP / "generated-runtime-check.php"
helper.write_text(
    r"""<?php
require __DIR__.'/autoload.php';
$bootstrap=require __DIR__.'/config/runtime.php';$runtime=$bootstrap(__DIR__);$app=$runtime['app'];
try {
$runtime['router']->routes();
$service=$app->container->get(App\Services\ArticleService::class);
$connection=$app->container->get(Corevia\Persistence\SqlConnection::class);
$before=$service->paginate()['total'];
try{$connection->transaction(function()use($service):void{$service->create(['name'=>'Must rollback']);throw new RuntimeException('Expected rollback');});}catch(RuntimeException){}
if($service->paginate()['total']!==$before){throw new RuntimeException('Generated services did not share the application transaction.');}
$row=$service->create(['name'=>'Service record']);
if($service->find($row['id'])['name']!=='Service record'){throw new RuntimeException('Service find failed.');}
if($service->update($row['id'],['name'=>'Updated'])['name']!=='Updated'||!$service->delete($row['id'])){throw new RuntimeException('Service mutation failed.');}
$request=new Corevia\Http\Request('POST','/articles',['content-type'=>'application/json'],'{"name":"Validated"}');
if((new App\Requests\StoreArticleRequest())->validated($request)!==['name'=>'Validated']){throw new RuntimeException('Request binding failed.');}
$policy=$app->container->get(App\Policies\ArticlePolicy::class);
$denied=new Corevia\Http\Request('GET','/articles',attributes:['client_ip'=>'203.0.113.1']);
if($policy->allows($denied,'write')){throw new RuntimeException('Policy allowed a remote caller.');}
$middleware=$app->container->get(App\Middleware\CheckPermission::class);
if($middleware->process($denied,fn()=>new Corevia\Http\Response([]))->status!==403){throw new RuntimeException('Middleware denial failed.');}
$out=App\Resources\ArticleResource::make(['id'=>1,'name'=>'Safe','password'=>'must not escape']);
if($out!==['id'=>1,'name'=>'Safe']){throw new RuntimeException('Resource serialization failed.');}
$job=new App\Jobs\SyncArticles();
if($job(['a'=>1])!==$job(['a'=>1])){throw new RuntimeException('Job is not deterministic.');}
$html=$app->container->get(Corevia\Http\View::class)->render('components.card',['title'=>'<b>Title</b>','text'=>'<script>bad</script>']);
if(!str_contains($html,'&lt;script&gt;')||str_contains($html,'<script>')){throw new RuntimeException('Component did not escape input.');}
}finally{$app->shutdown();}
echo "PASS generated service, request, policy, middleware, serializer, job, component and application tests\n";
""",
    encoding="utf-8",
)
probe = subprocess.run(
    [php, str(helper)], cwd=APP, env=env, capture_output=True, text=True, timeout=30
)
assert probe.returncode == 0, probe.stdout + probe.stderr
helper.unlink()

for path in (APP / "app").rglob("*.php"):
    p = subprocess.run([php, "-l", str(path)], capture_output=True, text=True)
    assert p.returncode == 0, (path, p.stdout, p.stderr)
sock = socket.socket()
sock.bind(("127.0.0.1", 0))
port = sock.getsockname()[1]
sock.close()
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


def request(method, path, data=None, expected=200, form=False):
    global checks
    headers = {}
    if data is not None:
        if form:
            data = urllib.parse.urlencode(data).encode()
            headers["Content-Type"] = "application/x-www-form-urlencoded"
        else:
            data = json.dumps(data).encode()
            headers["Content-Type"] = "application/json"
    req = urllib.request.Request(
        "http://127.0.0.1:" + str(port) + path, data=data, headers=headers, method=method
    )
    try:
        r = client.open(req, timeout=10)
    except urllib.error.HTTPError as error:
        r = error
    body = r.read().decode()
    assert r.status == expected, (method, path, r.status, body, (BASE / "http.log").read_text())
    checks += 1
    return body


try:
    for i in range(50):
        try:
            urllib.request.urlopen("http://127.0.0.1:" + str(port), timeout=0.3)
            break
        except Exception:
            time.sleep(0.1)
    request("GET", "/health")
    request("GET", "/probe")
    timed = json.loads(request("POST", "/api/audit_entries", {"message": "Recorded"}, 201))["data"]
    assert timed["message"] == "Recorded"
    manual = request("GET", "/manualinventory/products/create")
    manual_token = re.search('name="_token" value="([^"]+)"', manual).group(1)
    request(
        "POST",
        "/manualinventory/products",
        {"_token": manual_token, "name": "Manual tea", "price": "5.50", "active": "1"},
        form=True,
    )
    manual = request("GET", "/manualinventory/products/1")
    assert "Manual tea" in manual
    print(request("GET", "/api/inventory/products"))
    item = json.loads(
        request(
            "POST",
            "/api/inventory/products",
            {"name": "Tea", "price": "12.50", "active": True},
            201,
        )
    )
    print(item)
    product_id = str(item["data"]["id"])
    request(
        "POST", "/api/inventory/products", {"name": "Tea", "price": "12.50", "active": True}, 409
    )
    request(
        "POST",
        "/api/inventory/products",
        {"name": "Invalid", "price": "wrong", "active": "yes"},
        422,
    )
    request("GET", "/api/inventory/products/" + product_id)
    request("PATCH", "/api/inventory/products/" + product_id, {"price": "13.00"})
    page = request("GET", "/inventory/products/create")
    assert "<form" in page and 'name="_token"' in page, page
    token = re.search('name="_token" value="([^"]+)"', page).group(1)
    request(
        "POST",
        "/inventory/products",
        {"_token": token, "name": "Coffee", "price": "22.00", "active": "1"},
        form=True,
    )
    page = request("GET", "/inventory/products")
    assert "Coffee" in page and "Tea" in page, page
    request("POST", "/inventory/products", {"name": "No CSRF"}, 419, True)
    request("DELETE", "/api/inventory/products/" + product_id, expected=204)
    request("GET", "/api/inventory/products/" + product_id, expected=404)
    print(json.dumps({"passed": True, "checks": checks, "fixture": str(APP)}))
finally:
    server.terminate()
    server.wait(timeout=10)
    log.close()

from support import cleanup

print(json.dumps({"fixtures_removed": cleanup(ROOT, BASE)}))
