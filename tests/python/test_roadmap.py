"""Unit tests for the declarative ticket roadmap CLI."""

from __future__ import annotations

import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parents[2]
SCRIPT = REPO_ROOT / "scripts" / "tickets.py"


class RoadmapTestCase(unittest.TestCase):
    def setUp(self) -> None:
        self._tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self._tmp.cleanup)
        self.root = Path(self._tmp.name)

    def write_ticket(self, ticket_id: str, status: str = "open", priority: str = "p1") -> None:
        parts = ticket_id.split("-")
        topic = parts[1].lower() if len(parts) > 1 else "bugs"
        path = self.root / topic / f"{ticket_id}.md"
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(
            "---\n"
            f'id: "{ticket_id}"\n'
            f'title: "Ticket {ticket_id}"\n'
            f'status: "{status}"\n'
            f'priority: "{priority}"\n'
            'type: "bug"\n'
            'area: "backend"\n'
            'milestone: "correctness"\n'
            'created: "2026-12-10"\n'
            'updated: "2026-12-10"\n'
            "---\n"
            "## Summary\n\nTest fixture.\n",
            encoding="utf-8",
        )

    def write_roadmap(
        self,
        order: list[dict] | None = None,
        schema_version: int = 2,
        current_release: str = "candidate",
        release: str = "candidate",
        include_release: bool = True,
    ) -> None:
        entries: list[dict] = []
        for item in order or []:
            entry = {"id": item["id"]}
            if include_release:
                entry["release"] = item.get("release", release)
            entry["depends_on"] = item.get("depends_on", [])
            entries.append(entry)
        config = {
            "schema_version": schema_version,
            "current_release": current_release,
            "order": entries,
        }
        (self.root / "roadmap.json").write_text(json.dumps(config), encoding="utf-8")

    def write_raw_roadmap(self, config: dict) -> None:
        (self.root / "roadmap.json").write_text(json.dumps(config), encoding="utf-8")

    def run_cli(self, *args: str) -> subprocess.CompletedProcess:
        return subprocess.run(
            [sys.executable, str(SCRIPT), "--root", str(self.root), *args],
            capture_output=True,
            text=True,
            cwd=REPO_ROOT,
        )

    def assert_ok(self, result: subprocess.CompletedProcess) -> None:
        self.assertEqual(result.returncode, 0, result.stderr or result.stdout)

    def assert_fails(self, result: subprocess.CompletedProcess, needle: str) -> None:
        self.assertNotEqual(result.returncode, 0, result.stdout)
        self.assertIn(needle, (result.stderr or result.stdout).lower())

    def test_next_uses_explicit_order_not_priority(self) -> None:
        self.write_ticket("ASTCC-BUG-002", priority="p0")
        self.write_ticket("ASTCC-BUG-001", priority="p3")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": []},
                {"id": "ASTCC-BUG-002", "depends_on": []},
            ]
        )
        result = self.run_cli("next")
        self.assert_ok(result)
        self.assertIn("ASTCC-BUG-001", result.stdout)

    def test_next_skips_done_and_wontfix(self) -> None:
        self.write_ticket("ASTCC-BUG-001", status="done")
        self.write_ticket("ASTCC-BUG-002", status="wontfix")
        self.write_ticket("ASTCC-BUG-003", status="open")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": []},
                {"id": "ASTCC-BUG-002", "depends_on": []},
                {"id": "ASTCC-BUG-003", "depends_on": []},
            ]
        )
        result = self.run_cli("next")
        self.assert_ok(result)
        self.assertIn("ASTCC-BUG-003", result.stdout)

    def test_next_skips_blocked_and_needs_info(self) -> None:
        self.write_ticket("ASTCC-BUG-001", status="blocked")
        self.write_ticket("ASTCC-BUG-002", status="needs-info")
        self.write_ticket("ASTCC-BUG-003", status="open")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": []},
                {"id": "ASTCC-BUG-002", "depends_on": []},
                {"id": "ASTCC-BUG-003", "depends_on": []},
            ]
        )
        result = self.run_cli("next")
        self.assert_ok(result)
        self.assertIn("ASTCC-BUG-003", result.stdout)

    def test_in_progress_ticket_is_eligible(self) -> None:
        self.write_ticket("ASTCC-BUG-001", status="in-progress")
        self.write_ticket("ASTCC-BUG-002", status="open")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": []},
                {"id": "ASTCC-BUG-002", "depends_on": []},
            ]
        )
        result = self.run_cli("next")
        self.assert_ok(result)
        self.assertIn("ASTCC-BUG-001", result.stdout)

    def test_dependency_gating(self) -> None:
        self.write_ticket("ASTCC-BUG-001", status="open")
        self.write_ticket("ASTCC-BUG-002", status="open")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": []},
                {"id": "ASTCC-BUG-002", "depends_on": ["ASTCC-BUG-001"]},
            ]
        )
        result = self.run_cli("next")
        self.assert_ok(result)
        self.assertIn("ASTCC-BUG-001", result.stdout)

        self.write_ticket("ASTCC-BUG-001", status="done")
        result = self.run_cli("next")
        self.assert_ok(result)
        self.assertIn("ASTCC-BUG-002", result.stdout)

    def test_wontfix_dependency_is_satisfied(self) -> None:
        self.write_ticket("ASTCC-BUG-001", status="wontfix")
        self.write_ticket("ASTCC-BUG-002", status="open")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": []},
                {"id": "ASTCC-BUG-002", "depends_on": ["ASTCC-BUG-001"]},
            ]
        )
        result = self.run_cli("next")
        self.assert_ok(result)
        self.assertIn("ASTCC-BUG-002", result.stdout)

    def test_roadmap_distinguishes_blocked_needs_info_and_deps(self) -> None:
        self.write_ticket("ASTCC-BUG-001", status="blocked")
        self.write_ticket("ASTCC-BUG-002", status="needs-info")
        self.write_ticket("ASTCC-BUG-003", status="open")
        self.write_ticket("ASTCC-BUG-004", status="open")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": []},
                {"id": "ASTCC-BUG-002", "depends_on": []},
                {"id": "ASTCC-BUG-003", "depends_on": []},
                {"id": "ASTCC-BUG-004", "depends_on": ["ASTCC-BUG-003"]},
            ]
        )
        result = self.run_cli("roadmap")
        self.assert_ok(result)
        self.assertIn("blocked", result.stdout)
        self.assertIn("needs-info", result.stdout)
        self.assertIn("deps-unmet: ASTCC-BUG-003 (open)", result.stdout)

    def test_duplicate_ids_fail(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": []},
                {"id": "ASTCC-BUG-001", "depends_on": []},
            ]
        )
        self.assert_fails(self.run_cli("roadmap", "--validate"), "duplicate")

    def test_missing_active_ticket_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_ticket("ASTCC-BUG-002")
        self.write_roadmap([{"id": "ASTCC-BUG-001", "depends_on": []}])
        self.assert_fails(self.run_cli("roadmap", "--validate"), "missing from roadmap")

    def test_missing_done_ticket_is_allowed(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_ticket("ASTCC-BUG-002", status="done")
        self.write_roadmap([{"id": "ASTCC-BUG-001", "depends_on": []}])
        self.assert_ok(self.run_cli("roadmap", "--validate"))

    def test_unknown_ticket_id_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": []},
                {"id": "ASTCC-BUG-999", "depends_on": []},
            ]
        )
        self.assert_fails(self.run_cli("roadmap", "--validate"), "unknown ticket")

    def test_unknown_dependency_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_roadmap(
            [{"id": "ASTCC-BUG-001", "depends_on": ["ASTCC-BUG-999"]}]
        )
        self.assert_fails(self.run_cli("roadmap", "--validate"), "unknown dependency")

    def test_dependency_cycle_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_ticket("ASTCC-BUG-002")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": ["ASTCC-BUG-002"]},
                {"id": "ASTCC-BUG-002", "depends_on": ["ASTCC-BUG-001"]},
            ]
        )
        self.assert_fails(self.run_cli("roadmap", "--validate"), "cycle")

    def test_dependency_outside_order_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_ticket("ASTCC-BUG-002", status="done")
        self.write_roadmap(
            [{"id": "ASTCC-BUG-001", "depends_on": ["ASTCC-BUG-002"]}]
        )
        self.assert_fails(self.run_cli("roadmap", "--validate"), "not present in roadmap order")

    def test_invalid_schema_version_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_roadmap([{"id": "ASTCC-BUG-001", "depends_on": []}], schema_version=1)
        self.assert_fails(self.run_cli("roadmap", "--validate"), "schema_version")

    def test_missing_config_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.assert_fails(self.run_cli("roadmap", "--validate"), "missing roadmap config")

    def test_no_eligible_tickets_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001", status="done")
        self.write_ticket("ASTCC-BUG-002", status="blocked")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": []},
                {"id": "ASTCC-BUG-002", "depends_on": []},
            ]
        )
        self.assert_fails(self.run_cli("next"), "no eligible candidate")

    def test_json_outputs(self) -> None:
        self.write_ticket("ASTCC-BUG-001", status="done")
        self.write_ticket("ASTCC-BUG-002", status="open")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": []},
                {"id": "ASTCC-BUG-002", "depends_on": []},
            ]
        )
        roadmap = self.run_cli("roadmap", "--json")
        self.assert_ok(roadmap)
        payload = json.loads(roadmap.stdout)
        self.assertEqual(payload["current_release"], "candidate")
        self.assertFalse(payload["production_candidate_ready"])
        self.assertEqual(
            [row["id"] for row in payload["candidate_tickets"]],
            ["ASTCC-BUG-001", "ASTCC-BUG-002"],
        )
        self.assertEqual(payload["next_release_tickets"], [])
        self.assertEqual([row["id"] for row in payload["tickets"]], ["ASTCC-BUG-001", "ASTCC-BUG-002"])
        self.assertEqual(payload["next"], "ASTCC-BUG-002")

        next_result = self.run_cli("next", "--json")
        self.assert_ok(next_result)
        next_payload = json.loads(next_result.stdout)
        self.assertEqual(next_payload["ticket"]["id"], "ASTCC-BUG-002")
        self.assertEqual(next_payload["ticket"]["release"], "candidate")
        self.assertEqual(next_payload["status"], "next-candidate-ticket")
        self.assertIn("start ASTCC-BUG-002", next_payload["start"])
        self.assertIn("show ASTCC-BUG-002", next_payload["show"])

    def test_next_default_output_has_commands(self) -> None:
        self.write_ticket("ASTCC-BUG-001", status="open", priority="p0")
        self.write_roadmap([{"id": "ASTCC-BUG-001", "depends_on": []}])
        result = self.run_cli("next")
        self.assert_ok(result)
        self.assertIn("release: candidate", result.stdout)
        self.assertIn("priority: p0", result.stdout)
        self.assertIn("path:", result.stdout)
        self.assertIn("start: python3 scripts/tickets.py start ASTCC-BUG-001", result.stdout)
        self.assertIn("show: python3 scripts/tickets.py show ASTCC-BUG-001", result.stdout)

    def test_missing_release_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_roadmap([{"id": "ASTCC-BUG-001", "depends_on": []}], include_release=False)
        self.assert_fails(self.run_cli("roadmap", "--validate"), "release for")

    def test_invalid_release_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_roadmap([{"id": "ASTCC-BUG-001", "depends_on": [], "release": "later"}])
        self.assert_fails(self.run_cli("roadmap", "--validate"), "release for")

    def test_unknown_current_release_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_roadmap(
            [{"id": "ASTCC-BUG-001", "depends_on": []}],
            current_release="future-release",
        )
        self.assert_fails(self.run_cli("roadmap", "--validate"), "current_release")

    def test_empty_candidate_block_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_roadmap(
            [{"id": "ASTCC-BUG-001", "depends_on": [], "release": "next"}],
            current_release="candidate",
        )
        self.assert_fails(self.run_cli("roadmap", "--validate"), "at least one candidate")

    def test_candidate_after_next_release_boundary_fails(self) -> None:
        self.write_ticket("ASTCC-BUG-001")
        self.write_ticket("ASTCC-BUG-002")
        self.write_ticket("ASTCC-BUG-003")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": [], "release": "candidate"},
                {"id": "ASTCC-BUG-002", "depends_on": [], "release": "next"},
                {"id": "ASTCC-BUG-003", "depends_on": [], "release": "candidate"},
            ]
        )
        self.assert_fails(self.run_cli("roadmap", "--validate"), "next-release boundary")

    def test_next_selects_candidate_and_ignores_next_release(self) -> None:
        self.write_ticket("ASTCC-BUG-001", status="open")
        self.write_ticket("ASTCC-BUG-002", status="open")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": [], "release": "candidate"},
                {"id": "ASTCC-BUG-002", "depends_on": [], "release": "next"},
            ]
        )
        result = self.run_cli("next")
        self.assert_ok(result)
        self.assertIn("ASTCC-BUG-001", result.stdout)
        self.assertNotIn("\nASTCC-BUG-002\n", result.stdout)

    def test_next_reports_candidate_ready_and_never_selects_next_release(self) -> None:
        self.write_ticket("ASTCC-BUG-001", status="done")
        self.write_ticket("ASTCC-BUG-002", status="open")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": [], "release": "candidate"},
                {"id": "ASTCC-BUG-002", "depends_on": [], "release": "next"},
            ]
        )
        result = self.run_cli("next")
        self.assert_ok(result)
        self.assertIn("production release candidate ready", result.stdout)
        self.assertIn("No next-release ticket selected", result.stdout)
        self.assertNotIn("ASTCC-BUG-002", result.stdout)

        result_json = self.run_cli("next", "--json")
        self.assert_ok(result_json)
        payload = json.loads(result_json.stdout)
        self.assertEqual(payload["status"], "production-candidate-ready")
        self.assertIsNone(payload["ticket"])
        self.assertEqual([item["id"] for item in payload["next_release"]], ["ASTCC-BUG-002"])
        self.assertEqual(payload["next_release"][0]["eligibility"], "next-release")

    def test_roadmap_labels_and_separates_releases(self) -> None:
        self.write_ticket("ASTCC-BUG-001", status="done")
        self.write_ticket("ASTCC-BUG-002", status="open")
        self.write_roadmap(
            [
                {"id": "ASTCC-BUG-001", "depends_on": [], "release": "candidate"},
                {"id": "ASTCC-BUG-002", "depends_on": [], "release": "next"},
            ]
        )
        result = self.run_cli("roadmap")
        self.assert_ok(result)
        self.assertIn("PRODUCTION RELEASE CANDIDATE", result.stdout)
        self.assertIn("NEXT RELEASE", result.stdout)
        self.assertIn("production candidate ready", result.stdout)
        self.assertIn("next-release", result.stdout)

        result_json = self.run_cli("roadmap", "--json")
        self.assert_ok(result_json)
        payload = json.loads(result_json.stdout)
        self.assertTrue(payload["production_candidate_ready"])
        self.assertEqual([row["id"] for row in payload["candidate_tickets"]], ["ASTCC-BUG-001"])
        self.assertEqual([row["id"] for row in payload["next_release_tickets"]], ["ASTCC-BUG-002"])
        self.assertEqual(payload["next_release_tickets"][0]["release"], "next")


if __name__ == "__main__":
    unittest.main()
