"""Real separate-process lease recovery, heartbeat cancellation and generated-job CLI."""

import json, os, shutil, sqlite3, subprocess, sys, time, uuid
from pathlib import Path
from contextlib import closing
from support import cleanup

ROOT = Path(__file__).resolve().parents[2]
BASE = ROOT / "storage" / ("v402-queue-" + uuid.uuid4().hex)
BASE.mkdir(parents=True)
php = os.environ.get("COREVIA_PHP") or shutil.which("php")
env = {
    k: v
    for k, v in os.environ.items()
    if not k.startswith(("APP_", "AUTH_", "AI_", "COREVIA_", "DB_", "SMTP_", "MAIL_"))
}
env["APP_ENV"] = "development"
script = BASE / "worker.php"
database = BASE / "process.sqlite"
script.write_text(
    """<?php
require """
    + repr(str(ROOT / "autoload.php")).replace("\\\\", "/")
    + """;
use Corevia\\Core\\{JobWorker,JobClaim,JobControl,ScopeManager};
use Corevia\\Persistence\\{SqlConnection,SqlCoordinator};
$db=SqlConnection::connect(['driver'=>'sqlite','database'=>$argv[2]]);$db->execute('PRAGMA busy_timeout=5000');
$queue=new SqlCoordinator($db,'process_queue');$mode=$argv[1];$marker=$argv[3];
if($mode==='dispatch'){$queue->migrate();$db->execute('CREATE TABLE IF NOT EXISTS effects (operation_key TEXT PRIMARY KEY)');echo json_encode(['id'=>$queue->dispatch('work',[],true,$queue->clock())]);exit;}
if($mode==='cancel'){echo json_encode($queue->cancel($argv[4],$queue->clock()));exit;}
$worker=new JobWorker($queue,new ScopeManager(),['work'=>function(array $input,JobClaim $claim,$scope,JobControl $control)use($db,$mode,$marker):array{
    $scope->onClose(static fn()=>file_put_contents($marker.'.cleaned','cleaned'));
    $db->execute('INSERT OR IGNORE INTO effects (operation_key) VALUES (?)',[$claim->idempotencyKey()]);
    file_put_contents($marker,json_encode(['id'=>$claim->id,'attempt'=>$claim->attempt]));
    if($mode==='hold'){while(true){usleep(100000);$control->checkpoint();}}
    return ['effect_key'=>$claim->idempotencyKey()];
}],10,30000);
echo json_encode($worker->once());
""",
    encoding="utf-8",
)
checks = 0


def run(mode, marker, id=None):
    global checks
    args = [php, str(script), mode, str(database), str(marker)] + ([id] if id else [])
    p = subprocess.run(args, env=env, capture_output=True, text=True, timeout=40)
    assert p.returncode == 0, (mode, p.stdout, p.stderr)
    checks += 1
    return json.loads(p.stdout)


def wait_marker(marker, process):
    deadline = time.monotonic() + 10
    while not marker.exists():
        assert process.poll() is None, process.communicate()
        if time.monotonic() > deadline:
            raise AssertionError("Worker did not claim the job.")
        time.sleep(0.05)


def row(id):
    with closing(sqlite3.connect(database)) as db:
        db.row_factory = sqlite3.Row
        return dict(
            db.execute(
                "SELECT id,status,attempt,lease FROM process_queue_jobs WHERE id=?", (id,)
            ).fetchone()
        )


def hold(marker):
    return subprocess.Popen(
        [php, str(script), "hold", str(database), str(marker)],
        env=env,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        text=True,
    )


process = None
try:
    id = run("dispatch", BASE / "unused")["id"]
    marker = BASE / "killed"
    process = hold(marker)
    wait_marker(marker, process)
    assert run("recover", BASE / "competitor")["status"] == "empty"
    process.terminate()
    process.communicate(timeout=10)
    process = None
    expiry = row(id)["lease"]
    deadline = time.monotonic() + 20
    while time.time() < expiry + 1:
        assert time.monotonic() < deadline
        time.sleep(0.1)
    recovered = BASE / "recovered"
    assert run("recover", recovered)["status"] == "completed"
    assert row(id)["attempt"] == 2 and recovered.with_suffix(".cleaned").exists()
    with closing(sqlite3.connect(database)) as db:
        assert db.execute("SELECT COUNT(*) FROM effects").fetchone()[0] == 1

    id = run("dispatch", BASE / "unused")["id"]
    marker = BASE / "renewed"
    process = hold(marker)
    wait_marker(marker, process)
    first_lease = row(id)["lease"]
    until = time.monotonic() + 11
    while time.monotonic() < until:
        assert process.poll() is None, process.communicate()
        time.sleep(0.1)
    assert (
        row(id)["lease"] > first_lease
        and run("recover", BASE / "second-competitor")["status"] == "empty"
    )
    assert run("cancel", BASE / "unused", id)["status"] == "cancelling"
    out, err = process.communicate(timeout=10)
    assert process.returncode == 0, (out, err)
    process = None
    assert (
        json.loads(out)["status"] == "cancelled"
        and row(id)["status"] == "cancelled"
        and (BASE / "renewed.cleaned").exists()
    )
    print(
        json.dumps(
            {
                "passed": True,
                "checks": checks,
                "separate_process_claims": True,
                "killed_worker_recovery": True,
                "heartbeat_seconds": 11,
                "cancellation": "cooperative",
                "effect_rows_after_recovery": 1,
            }
        ),
        flush=True,
    )
finally:
    if process is not None and process.poll() is None:
        process.terminate()
        process.communicate(timeout=10)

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
env["SQLITE_DATABASE"] = str(APP / "storage/data.sqlite")


def cli(*args, good=True):
    global checks
    p = subprocess.run(
        [php, "corevia", *args], cwd=APP, env=env, capture_output=True, text=True, timeout=30
    )
    assert (p.returncode == 0) == good, (args, p.stdout, p.stderr)
    assert "private-input-value" not in p.stdout + p.stderr
    checks += 1
    return json.loads(p.stdout) if good else p.stderr


cli("make:job", "Normalize", "--module=Lab")
job = APP / "app/Lab/Jobs/Normalize.php"
source = job.read_text(encoding="utf-8").replace(
    "final class Normalize\n{",
    "final class Normalize\n{\n    public function __construct(private \\App\\Lab\\JobResource $resource) {}",
)
job.write_text(source, encoding="utf-8")
module = APP / "app/Lab/LabModule.php"
source = module.read_text(encoding="utf-8").replace(
    "    protected const MANIFEST",
    """    public function register(\\Corevia\\Core\\ModuleContext $context):void {
        parent::register($context);
        $context->container->scoped(JobResource::class,JobResource::class);
    }
    protected const MANIFEST""",
)
module.write_text(source, encoding="utf-8")
(APP / "app/Lab/JobResource.php").write_text(
    """<?php
namespace App\\Lab;
final class JobResource implements \\Corevia\\Core\\Disposable {
    private string $scope;
    public function __construct(private \\Corevia\\Core\\Corevia $app){
        $scope=$app->scopes->current();
        if($scope===null||$scope->kind!=='job'){throw new \\RuntimeException('Missing application job scope.');}
        $this->scope=$scope->id;
    }
    public function dispose():void {file_put_contents($this->app->basePath.'/storage/disposed.txt',$this->scope."\\n",FILE_APPEND);}
}
""",
    encoding="utf-8",
)
cli("coordination:migrate")
payload = BASE / "input.json"
payload.write_text('{"secret":"private-input-value","value":1}', encoding="utf-8")
ids = [
    cli("queue:dispatch", "lab.normalize", "--input=" + str(payload), "--idempotent")["job_id"]
    for _ in range(2)
]
results = cli("queue:work", "--max=2", "--lease=10", "--job-budget-ms=20000")
assert all(x["status"] == "completed" for x in results["processed"]), results
disposed = (APP / "storage/disposed.txt").read_text().splitlines()
assert len(disposed) == len(set(disposed)) == 2
assert cli("queue:show", ids[0])["status"] == "done"
pending = cli("queue:dispatch", "lab.normalize", "--input=" + str(payload), "--idempotent")[
    "job_id"
]
assert cli("queue:cancel", pending)["status"] == "cancelled"
cli("queue:retry", pending, good=False)
assert cli("queue:failed") == []
assert cli("queue:work", "--once")["stopped"] == "empty"
print(
    json.dumps(
        {
            "passed": True,
            "checks": checks,
            "generated_job_cli": True,
            "scoped_dependencies_disposed": 2,
            "operator_metadata_private": True,
        }
    ),
    flush=True,
)
print(json.dumps({"fixtures_removed": cleanup(ROOT, BASE)}))
