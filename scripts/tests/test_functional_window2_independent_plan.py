import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from scripts import functional_window2_http as http
from scripts.functional_window2_independent_plan import generate


class IndependentPlanRunnerTests(unittest.TestCase):
    def _generated_plan(self, root: Path) -> Path:
        catalog = root / "catalog.json"
        b21r = root / "b21r.json"
        release = root / "release.json"
        plan = root / "plan.json"
        catalog.write_text(json.dumps({"fixture": {"B04": {"id": 104}, "B05": {"id": 105}}}), encoding="utf-8")
        b21r.write_text(json.dumps({"fixture": {"medical_item_id": 2101}}), encoding="utf-8")
        release.write_text(json.dumps({"status": "verified", "active_sha": "a" * 40}), encoding="utf-8")
        generate(catalog, b21r, release, plan)
        return plan

    def _run_with_bodies(self, plan: Path, root: Path, bodies: dict[str, dict]) -> int:
        output = root / ("report-" + str(len(list(root.glob("report-*.json")))) + ".json")

        def fake_request(_base_url, case, _timeout, _tls_context=None, _credentials=None):
            body = bodies[case.case_id]
            return 200, 1, body, http._assert_response(body, case.assertions, {}), {}

        with patch.object(http, "_request", side_effect=fake_request):
            return http.run(
                plan,
                "http://127.0.0.1:1",
                output,
                timeout=1,
                mode="local",
                credential_values={"machine_native": "synthetic-machine", "native_membership_regular": "synthetic-bearer"},
            )

    def test_generated_plan_accepts_b21r_expected_id_and_explicit_b05_null(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            plan = self._generated_plan(root)
            bodies = {
                "B04": {"data": {"pricing": {"comparison_status": "no_savings", "savings_cents": 0}}},
                "B05": {"data": {"pricing": {"comparison_status": "data_inconsistent", "savings_cents": None}}},
                "B21r": {"data": {"items": [{"id": 2101}], "totals": {"item_count": 1}}},
            }
            self.assertEqual(self._run_with_bodies(plan, root, bodies), 0)

    def test_generated_plan_rejects_b21r_wrong_id_and_b05_missing_field(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            plan = self._generated_plan(root)
            valid_b04 = {"data": {"pricing": {"comparison_status": "no_savings", "savings_cents": 0}}}
            valid_b21r = {"data": {"items": [{"id": 2101}], "totals": {"item_count": 1}}}
            cases = [
                ("wrong medical item id", {"B04": valid_b04, "B05": {"data": {"pricing": {"comparison_status": "data_inconsistent", "savings_cents": None}}}, "B21r": {"data": {"items": [{"id": 9999}], "totals": {"item_count": 1}}}}),
                ("missing explicit null field", {"B04": valid_b04, "B05": {"data": {"pricing": {"comparison_status": "data_inconsistent"}}}, "B21r": valid_b21r}),
            ]
            for label, bodies in cases:
                with self.subTest(label=label):
                    self.assertNotEqual(self._run_with_bodies(plan, root, bodies), 0)

    def test_generated_plan_rejects_two_b21r_lines_even_when_totals_report_one(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            plan = self._generated_plan(root)
            bodies = {
                "B04": {"data": {"pricing": {"comparison_status": "no_savings", "savings_cents": 0}}},
                "B05": {"data": {"pricing": {"comparison_status": "data_inconsistent", "savings_cents": None}}},
                "B21r": {"data": {"items": [{"id": 2101}, {"id": 9999}], "totals": {"item_count": 1}}},
            }
            self.assertNotEqual(self._run_with_bodies(plan, root, bodies), 0)


if __name__ == "__main__":
    unittest.main()
