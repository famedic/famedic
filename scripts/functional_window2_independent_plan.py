#!/usr/bin/env python3
"""Bind the independent B04/B05/B21r read plan to the active fixture IDs."""
from __future__ import annotations

import argparse
import json
import re
from pathlib import Path

SHA_RE = re.compile(r"^[0-9a-f]{40}$", re.I)
NAMESPACE = "akubica-uat-batch2-independent-v1"


def load(path: Path) -> dict:
    value = json.loads(path.read_text(encoding="utf-8"))
    if not isinstance(value, dict):
        raise ValueError("JSON_OBJECT_REQUIRED")
    return value


def fixture_id(data: dict, key: str) -> int:
    value = data.get("fixture", {}).get(key, data.get("fixtures", {}).get(key, {}))
    if isinstance(value, dict):
        value = value.get("id")
    if type(value) is not int or value <= 0:
        raise ValueError(f"FIXTURE_ID_MISSING:{key}")
    return value


def generate(catalog: Path, b21r: Path, release: Path, output: Path) -> dict:
    catalog_data = load(catalog)
    b21r_data = load(b21r)
    release_data = load(release)
    sha = release_data.get("active_sha")
    if release_data.get("status") not in {"verified", "PASS"} or not isinstance(sha, str) or not SHA_RE.fullmatch(sha):
        raise ValueError("RELEASE_SOURCE_UNVERIFIED")
    b04 = fixture_id(catalog_data, "B04")
    b05 = fixture_id(catalog_data, "B05")
    medical = b21r_data.get("fixture", {}).get("medical_item_id")
    if type(medical) is not int or medical <= 0:
        raise ValueError("B21R_MEDICAL_ITEM_ID_MISSING")
    auth = {"machine_alias": "machine_native", "bearer_alias": "native_membership_regular"}
    plan = {
        "schema": "it0061-functional-window-2-independent.v1",
        "namespace": NAMESPACE,
        "scenario": "functional-window-2-independent",
        "credential_scenario": "functional-window-2-independent",
        "credential_namespace": NAMESPACE,
        "id_source": "runtime-fixture-output",
        "qa_guards": {
            "target_env": "staging",
            "expected_release_sha": sha,
            "qa_writes_authorized": "1",
            "https_verified": True,
        },
        "selection": {"authorized_ids": ["B04", "B05", "B21r"], "expected_request_count": 3},
        "requests": [
            {"id": "B04", "method": "GET", "path": f"/catalog/laboratory-tests/{b04}", "expected_status": 200, "auth": auth, "assertions": {"equals": {"data.pricing.comparison_status": "no_savings", "data.pricing.savings_cents": 0}}},
            {"id": "B05", "method": "GET", "path": f"/catalog/laboratory-tests/{b05}", "expected_status": 200, "auth": auth, "assertions": {"equals": {"data.pricing.comparison_status": "data_inconsistent", "data.pricing.savings_cents": None}}},
            {"id": "B21r", "method": "GET", "path": "/cart?service_line=medical_services", "expected_status": 200, "auth": auth, "assertions": {"required_paths": ["data.items", "data.totals"], "lengths": {"data.items": 1}, "equals": {"data.totals.item_count": 1}, "contains": [{"path": "data.items", "equals": {"id": medical}}]}},
        ],
        "cleanup": [],
    }
    if output.exists() or output.is_symlink():
        raise ValueError("OUTPUT_EXISTS")
    output.write_text(json.dumps(plan, ensure_ascii=False, indent=2) + "\n", encoding="utf-8", newline="\n")
    return {"status": "PASS", "sha": sha, "namespace": NAMESPACE, "requests": 3, "fixture_ids": {"B04": b04, "B05": b05, "B21r_medical_item": medical}}


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--catalog-apply", type=Path, required=True)
    parser.add_argument("--b21r-apply", type=Path, required=True)
    parser.add_argument("--release-source", type=Path, required=True)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    try:
        print(json.dumps(generate(args.catalog_apply, args.b21r_apply, args.release_source, args.output), sort_keys=True))
        return 0
    except (OSError, ValueError, json.JSONDecodeError) as exc:
        print(f"BLOCKED: {exc}")
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
