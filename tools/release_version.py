"""Read the PHP framework version; SDK/protocol versions are independent."""

from pathlib import Path
import re


def framework_version(source=None):
    if source is None:
        source = (
            Path(__file__).resolve().parents[1] / "packages/core/src/Version.php"
        ).read_bytes()
    if isinstance(source, bytes):
        source = source.decode("utf-8")
    match = re.search(r"public const VERSION = '([0-9]+[.][0-9]+[.][0-9]+)';", source)
    if not match:
        raise ValueError("Invalid central PHP framework version.")
    return match.group(1)
