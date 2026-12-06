"""Fixture cleanup confined to this suite's UUID directories."""

import os
from pathlib import Path
import re
import shutil


def cleanup(root, base):
    if os.environ.get("COREVIA_KEEP_FIXTURES") == "1":
        return False
    target = Path(base).resolve(strict=True)
    storage = (Path(root) / "storage").resolve(strict=True)
    if target.parent != storage or not re.fullmatch(
        r"(v402-(p0|mvc|admin|queue)|v4-packaging)-[a-f0-9]{32}", target.name
    ):
        raise RuntimeError("Refusing cleanup outside an owned test fixture directory.")
    shutil.rmtree(target)
    return True
