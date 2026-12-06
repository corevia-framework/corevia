"""Actual root/split HTTP error boundaries, bootstrap failures and production privacy."""

from pathlib import Path
import http.client, json, os, shutil, socket, subprocess, time, urllib.request, urllib.error, uuid

ROOT = Path(__file__).resolve().parents[2]
BASE = ROOT / "storage" / ("v402-errors-" + uuid.uuid4().hex)
BASE.mkdir()
php = os.environ.get("COREVIA_PHP") or shutil.which("php")
env = {
    k: v
    for k, v in os.environ.items()
    if not k.startswith(("APP_", "AUTH_", "AI_", "DB_", "SMTP_", "MAIL_", "COREVIA_"))
}
bootstrap = r"""<?php
require_once dirname(__DIR__).'/autoload.php';
function fixtureFailure(string $argument):never{echo 'PRIVATE_PARTIAL_OUTPUT';throw new RuntimeException('Safe fixture failure');}
return static function(string $base):array{
 $app=\Corevia\Core\Corevia::create($base,config:new \Corevia\Core\ConfigRepository(['app'=>['debug'=>true]]));$app->boot();
 $router=new \Corevia\Http\Router($app);$router->resourceApiPrefix('/api');
 $router->get('/',static fn()=>\Corevia\Http\Response::html('<h1>Fixture home</h1>'));
 $router->get('/fail',static fn()=>fixtureFailure('PRIVATE_ARGUMENT'));
 $router->get('/secret',static function():never{throw new RuntimeException('password=PRIVATE_PASSWORD token=PRIVATE_TOKEN');});
 $router->get('/api/fail',static function():never{throw new RuntimeException('PRIVATE_API_DIAGNOSTIC');});
 $router->get('/stream',static fn()=>\Corevia\Http\Response::events(static function(callable $emit)use($base):void{
  $emit('first',['ok'=>true]);$deadline=microtime(true)+4;$release=$base.'/storage/stream.release';
  while(microtime(true)<$deadline){clearstatcache(true,$release);if(is_file($release)){break;}usleep(10000);}
  $emit('second',['ok'=>true]);
 }));

 return compact('app','router');
};"""
subprocess.run(
    [
        php,
        "-n",
        "-d",
        "disable_functions=ctype_digit",
        str(ROOT / "tests/v402/request-globals.php"),
    ],
    cwd=ROOT,
    env=env,
    check=True,
)
checks = 0
for boundary in ["root", "split"]:
    app = BASE / boundary
    app.mkdir()
    (app / "config").mkdir()
    (app / "storage").mkdir()
    (app / "public").mkdir()
    shutil.copytree(ROOT / "packages", app / "packages")
    shutil.copyfile(ROOT / "autoload.php", app / "autoload.php")
    shutil.copyfile(
        ROOT
        / ("public/index.php" if boundary == "root" else "starters/application/index.php.stub"),
        app / "public/index.php",
    )
    for name in ["web.php", "bootstrap.php", "runtime.php"]:
        (app / "config" / name).write_text(bootstrap, encoding="utf-8")
    for mode, debug, diagnostics in [
        ("production", "true", False),
        ("staging", "true", False),
        ("development", "false", False),
        ("development", "true", True),
    ]:
        sock = socket.socket()
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
        sock.close()
        origin = "http://127.0.0.1:" + str(port)
        child = {
            **env,
            "APP_ENV": mode,
            "APP_DEBUG": debug,
            "APP_URL": origin,
            "SMTP_PASSWORD": "PRIVATE_ENVIRONMENT",
        }
        log = (BASE / (boundary + "-" + mode + "-" + debug + ".log")).open("wb")
        server = subprocess.Popen(
            [
                php,
                "-n",
                "-d",
                "disable_functions=ctype_digit",
                "-d",
                "display_errors=1",
                "-d",
                "output_buffering=4096",
                "-S",
                "127.0.0.1:" + str(port),
                "-t",
                "public",
                "public/index.php",
            ],
            cwd=app,
            env=child,
            stdout=log,
            stderr=log,
        )

        def request(path, status=500, accept="text/html", method="GET", data=None):
            global checks
            req = urllib.request.Request(
                origin + path,
                data=data,
                headers={
                    "Accept": accept,
                    "X-Request-Id": "bad<script>",
                    "Authorization": "Bearer PRIVATE_HEADER",
                    "Cookie": "session=PRIVATE_COOKIE",
                },
                method=method,
            )
            try:
                r = urllib.request.urlopen(req, timeout=10)
            except urllib.error.HTTPError as e:
                r = e
            body = r.read().decode("utf-8")
            assert r.status == status, (boundary, mode, debug, path, r.status)
            for marker in [
                "PRIVATE_ARGUMENT",
                "PRIVATE_PARTIAL_OUTPUT",
                "PRIVATE_ENVIRONMENT",
                "PRIVATE_PASSWORD",
                "PRIVATE_TOKEN",
                "PRIVATE_HEADER",
                "PRIVATE_COOKIE",
                "PRIVATE_API_DIAGNOSTIC",
            ]:
                assert marker not in body, (boundary, mode, path, "diagnostic leak")
            assert str(app) not in body and "<script>" not in body
            checks += 1
            return body, r.headers

        try:
            for _ in range(100):
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                        break
                except OSError:
                    time.sleep(0.05)
            request("/", 200)
            body, headers = request("/fail?debug=true")
            assert ("Development diagnostics" in body) == diagnostics
            assert ("Safe fixture failure" in body) == diagnostics
            assert (
                headers["Cache-Control"] == "no-store"
                and "style-src 'nonce-" in headers["Content-Security-Policy"]
            )
            if diagnostics:
                assert "Stack trace" in body and "config/" in body
            request("/secret")
            body, _ = request("/fail", accept="application/json")
            assert body.startswith("{") and "Stack trace" not in body
            body, _ = request("/api/fail")
            assert body.startswith("{")
            body, _ = request("/missing", 404)
            assert "Page not found" in body
            body, _ = request("/fail", method="HEAD")
            assert body == ""
            request("/fail", 413, method="POST", data=b"x" * 70000)
            body, _ = request("/cvp", 404)
            assert body.startswith("{")
            # A real stream must reach the client before the producer is released.
            release = app / "storage/stream.release"
            release.unlink(missing_ok=True)
            conn = http.client.HTTPConnection("127.0.0.1", port, timeout=2)
            try:
                conn.request("GET", "/stream", headers={"Accept": "text/event-stream"})
                stream = conn.getresponse()
                assert stream.status == 200
                first = stream.read(1)
                assert first == b"e", "SSE first chunk was buffered."
                release.write_text("release", encoding="utf-8")
                content = first + stream.read()
                assert b"event: second" in content and b"event: done" in content
                checks += 1
            finally:
                release.write_text("release", encoding="utf-8")
                conn.close()
            # A failure while requiring configuration must use the same safe boundary.
            failure = "<?php echo 'PRIVATE_PARTIAL_OUTPUT'; throw new RuntimeException('password=PRIVATE_PASSWORD');"
            for name in ["web.php", "runtime.php"]:
                (app / "config" / name).write_text(failure, encoding="utf-8")
            body, _ = request("/fail")
            assert ("Development diagnostics" in body) == diagnostics
            for name in ["web.php", "runtime.php"]:
                (app / "config" / name).write_text("<?php if (", encoding="utf-8")
            body, _ = request("/fail")
            assert ("ParseError" in body) == diagnostics
        finally:
            server.terminate()
            server.wait(timeout=10)
            log.close()
            for name in ["web.php", "runtime.php"]:
                (app / "config" / name).write_text(bootstrap, encoding="utf-8")
print(
    json.dumps(
        {
            "passed": True,
            "checks": checks,
            "boundaries": ["root", "split"],
            "modes": [
                "production-forced-off",
                "staging-forced-off",
                "development-off",
                "development-on",
            ],
            "private_fixture": str(BASE),
        }
    )
)
