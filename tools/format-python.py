"""Format tracked Python source only; exclude generated contracts and private runtime files."""

from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parent.parent
files = (
    subprocess.check_output(
        ["git", "-c", "safe.directory=" + ROOT.as_posix(), "ls-files", "-z", "*.py"],
        cwd=ROOT,
    )
    .decode()
    .split("\0")
)
files = [
    name
    for name in files
    if name
    and not name.startswith(("contracts/generated/", "packages/protocol/templates/", "storage/"))
]
raise SystemExit(subprocess.call([sys.executable, "-m", "black", *sys.argv[1:], *files], cwd=ROOT))
