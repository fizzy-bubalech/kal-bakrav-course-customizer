"""Unit tests for the release tag version guard."""

from __future__ import annotations

import re
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parents[2]
SCRIPT = REPO_ROOT / "tests" / "release" / "check_version.py"
PLUGIN_FILE = Path("src") / "course-customizer-php8.1.php"


def plugin_source(
    version: str = "0.4.0",
    name: str = "Course Customizer",
    constant: str | None = None,
) -> str:
    constant = version if constant is None else constant
    return (
        "<?php\n"
        "/**\n"
        f" * Plugin Name: {name}\n"
        f" * Version: {version}\n"
        " */\n"
        f'define("COURSE_CUSTOMIZER_VERSION", "{constant}");\n'
    )


def readme_source(*versions: str) -> str:
    sections = "\n".join(f"### {version}\n\n- Changes.\n" for version in versions)
    return f"# Course Customizer\n\n## Changelog\n\n{sections}"


class VersionGuardTestCase(unittest.TestCase):
    def setUp(self) -> None:
        self._tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self._tmp.cleanup)
        self.root = Path(self._tmp.name)

    def write_fixture(
        self,
        version: str = "0.4.0",
        *,
        plugin: str | None = None,
        readme: str | None = None,
    ) -> None:
        plugin_path = self.root / PLUGIN_FILE
        plugin_path.parent.mkdir(parents=True, exist_ok=True)
        plugin_path.write_text(plugin or plugin_source(version), encoding="utf-8")
        (self.root / "README.md").write_text(readme or readme_source(version), encoding="utf-8")

    def run_guard(self, tag: str, root: Path | None = None) -> subprocess.CompletedProcess[str]:
        return subprocess.run(
            [sys.executable, str(SCRIPT), tag, "--root", str(root or self.root)],
            check=False,
            capture_output=True,
            text=True,
        )

    def assert_guard_fails(self, tag: str, message: str) -> None:
        result = self.run_guard(tag)
        self.assertNotEqual(0, result.returncode, result.stdout + result.stderr)
        self.assertIn(message, result.stderr)
        self.assertIn("[release-version] error:", result.stderr)

    def test_current_repository_version_passes(self) -> None:
        plugin = (REPO_ROOT / PLUGIN_FILE).read_text(encoding="utf-8")
        match = re.search(r"^[ \t/*#@]*Version:\s*(\S+)\s*$", plugin, re.MULTILINE)
        self.assertIsNotNone(match)
        version = match.group(1)

        result = self.run_guard(f"v{version}", REPO_ROOT)

        self.assertEqual(0, result.returncode, result.stdout + result.stderr)
        self.assertIn(f"tag v{version} matches plugin {version}", result.stdout)

    def test_0_3_7_fixture_passes(self) -> None:
        self.write_fixture("0.3.7")

        result = self.run_guard("v0.3.7")

        self.assertEqual(0, result.returncode, result.stdout + result.stderr)
        self.assertIn("tag v0.3.7 matches plugin 0.3.7", result.stdout)

    def test_0_4_0_fixture_passes(self) -> None:
        self.write_fixture("0.4.0")

        result = self.run_guard("v0.4.0")

        self.assertEqual(0, result.returncode, result.stdout + result.stderr)
        self.assertIn("tag v0.4.0 matches plugin 0.4.0", result.stdout)

    def test_release_candidate_fixture_passes(self) -> None:
        self.write_fixture("0.4.1-rc1")

        result = self.run_guard("v0.4.1-rc1")

        self.assertEqual(0, result.returncode, result.stdout + result.stderr)
        self.assertIn("tag v0.4.1-rc1 matches plugin 0.4.1-rc1", result.stdout)

    def test_release_candidate_zero_fixture_passes(self) -> None:
        self.write_fixture("1.2.3-rc0")

        result = self.run_guard("v1.2.3-rc0")

        self.assertEqual(0, result.returncode, result.stdout + result.stderr)
        self.assertIn("tag v1.2.3-rc0 matches plugin 1.2.3-rc0", result.stdout)

    def test_tag_only_accepts_stable_and_release_candidate(self) -> None:
        for tag, version in (("v0.4.1", "0.4.1"), ("v0.4.1-rc1", "0.4.1-rc1")):
            with self.subTest(tag=tag):
                result = subprocess.run(
                    [sys.executable, str(SCRIPT), tag, "--tag-only"],
                    check=False,
                    capture_output=True,
                    text=True,
                )
                self.assertEqual(0, result.returncode, result.stdout + result.stderr)
                self.assertIn(f"tag {tag} is a valid release tag", result.stdout)
                self.assertEqual(version, tag.removeprefix("v"))

    def test_tag_version_mismatch_fails(self) -> None:
        self.write_fixture("0.4.0")

        self.assert_guard_fails("v0.4.1", "plugin header Version is '0.4.0'")

    def test_plugin_header_version_mismatch_fails(self) -> None:
        self.write_fixture(plugin=plugin_source(version="0.3.7"))

        self.assert_guard_fails("v0.4.0", "plugin header Version is '0.3.7'")

    def test_constant_version_mismatch_fails(self) -> None:
        self.write_fixture(plugin=plugin_source(version="0.4.0", constant="0.3.7"))

        self.assert_guard_fails("v0.4.0", "COURSE_CUSTOMIZER_VERSION is '0.3.7'")

    def test_plugin_name_mismatch_fails(self) -> None:
        self.write_fixture(plugin=plugin_source(name="Other Plugin"))

        self.assert_guard_fails("v0.4.0", "plugin header name is 'Other Plugin'")

    def test_topmost_readme_changelog_mismatch_fails(self) -> None:
        self.write_fixture(readme=readme_source("0.3.7", "0.4.0"))

        self.assert_guard_fails(
            "v0.4.0",
            "topmost README changelog section is '0.3.7'",
        )

    def test_release_candidate_metadata_must_match_exactly(self) -> None:
        self.write_fixture("0.4.1")

        self.assert_guard_fails("v0.4.1-rc1", "plugin header Version is '0.4.1'")
        self.write_fixture(plugin=plugin_source(version="0.4.1-rc1", constant="0.4.1"))
        self.assert_guard_fails(
            "v0.4.1-rc1",
            "COURSE_CUSTOMIZER_VERSION is '0.4.1'",
        )
        self.write_fixture(readme=readme_source("0.4.1"))
        self.assert_guard_fails(
            "v0.4.1-rc1",
            "topmost README changelog section is '0.4.1'",
        )

    def test_missing_readme_changelog_fails(self) -> None:
        self.write_fixture(readme="# Course Customizer\n\nNo changelog.\n")

        self.assert_guard_fails("v0.4.0", "topmost README changelog section is None")

    def test_bad_tags_are_rejected(self) -> None:
        self.write_fixture("0.4.0")

        for tag in (
            "0.4.0",
            "V0.4.0",
            "v0.4",
            "v0.4.0.0",
            "v0.4.0-rc",
            "v0.4.0-RC1",
            "v0.4.0-rc.1",
            "v0.4.0-rc01",
            "v0.4.0-rc1x",
            "v0.4.0-beta1",
            "v0.4.0-candidate",
            "v0.4.0-rc1+build.1",
            "v0.4.0+build.1",
            "v00.4.0",
            "v01.4.0",
            "v0.4.00",
            "release-v0.4.0",
        ):
            with self.subTest(tag=tag):
                self.assert_guard_fails(tag, "is not lowercase exact SemVer")


if __name__ == "__main__":
    unittest.main()
