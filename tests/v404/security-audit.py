"""Advisory gate failures are never converted into clean results."""

import importlib.util
import json
from pathlib import Path
import unittest

spec = importlib.util.spec_from_file_location(
    "security_audit", Path(__file__).resolve().parents[2] / "tools/security-audit.py"
)
audit = importlib.util.module_from_spec(spec)
spec.loader.exec_module(audit)


class SecurityAudit(unittest.TestCase):
    def test_clean_composer(self):
        self.assertEqual(audit.outcome("composer", 0, '{"advisories":{}}')["status"], "PASS")

    def test_advisories_fail_even_with_zero_exit(self):
        self.assertEqual(
            audit.outcome("composer", 0, '{"advisories":{"package":[{}]}}')["status"], "FAIL"
        )

    def test_network_and_exit_failures(self):
        self.assertEqual(audit.outcome("composer", 2, '{"advisories":{}}')["status"], "FAIL")
        self.assertEqual(
            audit.outcome("composer", 0, '{"advisories":{},"unreachable":["registry"]}')["status"],
            "FAIL",
        )

    def test_malformed_and_missing_output(self):
        for data in ("", "{}", "[]", "not json", '{"advisories":null}'):
            self.assertEqual(audit.outcome("composer", 0, data)["status"], "FAIL")

    def test_abandoned_is_not_clean(self):
        self.assertEqual(
            audit.outcome("composer", 0, '{"advisories":{},"abandoned":{"package":"replacement"}}')[
                "status"
            ],
            "FAIL",
        )

    def test_npm_counts_and_errors(self):
        counts = dict.fromkeys(("info", "low", "moderate", "high", "critical", "total"), 0)
        data = {"metadata": {"vulnerabilities": counts}}
        self.assertEqual(audit.outcome("npm", 0, json.dumps(data))["status"], "PASS")
        counts["high"] = 1
        counts["total"] = 1
        self.assertEqual(audit.outcome("npm", 0, json.dumps(data))["status"], "FAIL")
        counts["total"] = 0
        self.assertEqual(audit.outcome("npm", 0, json.dumps(data))["status"], "FAIL")
        self.assertEqual(
            audit.outcome("npm", 1, '{"error":{"code":"ENOTFOUND"}}')["status"], "FAIL"
        )


if __name__ == "__main__":
    unittest.main()
