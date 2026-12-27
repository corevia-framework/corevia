"""Two actual migrators contend on a new private SQLite database; existing databases are excluded."""

import json
from pathlib import Path
import sqlite3
import subprocess
import uuid

ROOT = Path(__file__).resolve().parents[2]
base = ROOT / "storage" / ("v404-migration-race-" + uuid.uuid4().hex)
(base / "migrations").mkdir(parents=True)
(base / "migrations/001_records.json").write_text(
    json.dumps(
        {
            "id": "001_records",
            "up": {
                "sqlite": [
                    "CREATE TABLE cv404_records (id INTEGER PRIMARY KEY, label TEXT NOT NULL)",
                    "INSERT INTO cv404_records VALUES (1, 'retained')",
                ]
            },
            "down": {"sqlite": ["DROP TABLE cv404_records"]},
        }
    ),
    encoding="utf-8",
)
command = ["php", str(ROOT / "tests/v404/migration-worker.php"), str(base)]
children = []
try:
    for _ in range(2):
        children.append(
            subprocess.Popen(command, cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
        )
    rows = []
    for child in children:
        out, err = child.communicate(timeout=20)
        assert child.returncode == 0, err.decode()
        rows.append(json.loads(out))
    assert sorted(len(row["executed"]) for row in rows) == [0, 1]
    with sqlite3.connect(base / "data.sqlite") as connection:
        assert (
            connection.execute("SELECT label FROM cv404_records WHERE id=1").fetchone()[0]
            == "retained"
        )
        assert connection.execute("SELECT COUNT(*) FROM cv_app_migrations").fetchone()[0] == 1
    report = {
        "passed": True,
        "workers": 2,
        "results": rows,
        "history_rows": 1,
        "data_preserved": True,
    }
    (base / "report.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(report))
finally:
    for child in children:
        if child.poll() is None:
            child.kill()
            child.wait(timeout=5)
