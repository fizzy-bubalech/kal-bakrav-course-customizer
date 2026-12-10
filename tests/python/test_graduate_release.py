"""Dry-run and safety tests for workflow-scripts/graduate-release.sh."""

from __future__ import annotations

import hashlib
import os
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parents[2]
SCRIPT = REPO_ROOT / "workflow-scripts" / "graduate-release.sh"
CHECK_VERSION = REPO_ROOT / "tests" / "release" / "check_version.py"

PLUGIN_SOURCE = """<?php
/**
 * Plugin Name: Course Customizer
 * Version: 0.4.0
 */
define("COURSE_CUSTOMIZER_VERSION", "0.4.0");
"""

README_SOURCE = """# Course Customizer

## Changelog

### 0.4.0

- Previous release.
"""


class GraduateReleaseDryRunTest(unittest.TestCase):
    def setUp(self) -> None:
        self._tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self._tmp.cleanup)
        self.root = Path(self._tmp.name)
        self._build_fixture()

    def _run(self, *args: str) -> subprocess.CompletedProcess[str]:
        env = os.environ.copy()
        env.update(
            {
                "ASTCC_STAGING_PROJECT": str(self.root / "staging"),
                "PATH": f"{self.root / 'bin'}:{env.get('PATH', '')}",
            }
        )
        return subprocess.run(
            ["bash", str(self.root / "workflow-scripts" / "graduate-release.sh"), *args],
            cwd=self.root,
            env=env,
            check=False,
            capture_output=True,
            text=True,
        )

    def _git(self, *args: str, cwd: Path | None = None) -> str:
        result = subprocess.run(
            ["git", *args],
            cwd=cwd or self.root,
            check=True,
            capture_output=True,
            text=True,
        )
        return result.stdout.strip()

    def _build_fixture(self) -> None:
        (self.root / "src").mkdir()
        (self.root / "src" / "course-customizer-php8.1.php").write_text(
            PLUGIN_SOURCE, encoding="utf-8"
        )
        (self.root / "README.md").write_text(README_SOURCE, encoding="utf-8")
        (self.root / "LICENSE").write_text("License\n", encoding="utf-8")
        (self.root / "src" / "composer.phar").write_text("stub\n", encoding="utf-8")
        (self.root / "tests" / "release").mkdir(parents=True)
        shutil.copy2(CHECK_VERSION, self.root / "tests" / "release" / "check_version.py")
        (self.root / "tests" / "fixtures").mkdir()
        (self.root / "tests" / "fixtures" / "require-staging.php").write_text(
            "<?php\n", encoding="utf-8"
        )
        (self.root / "tests" / "vendor" / "bin").mkdir(parents=True)
        (self.root / "tests" / "vendor" / "bin" / "phpunit").write_text("", encoding="utf-8")
        for script in ("verify-archive.sh", "activation-smoke.sh"):
            stub = self.root / "tests" / "release" / script
            stub.write_text("#!/usr/bin/env bash\nexit 0\n", encoding="utf-8")
            stub.chmod(0o755)
        (self.root / "workflow-scripts").mkdir()
        shutil.copy2(SCRIPT, self.root / "workflow-scripts" / "graduate-release.sh")
        (self.root / "playwright").mkdir()
        (self.root / "playwright" / ".env").write_text(
            "E2E_STUDENT_USER=e2e_student\nE2E_ADMIN_USER=e2e_admin\n",
            encoding="utf-8",
        )
        (self.root / "playwright.config.ts").write_text("", encoding="utf-8")
        (self.root / "node_modules").mkdir()
        (self.root / "package.json").write_text("{}\n", encoding="utf-8")
        (self.root / ".distignore").write_text(".git\n", encoding="utf-8")
        (self.root / "scripts").mkdir()
        (self.root / "scripts" / "tickets.py").write_text(
            "#!/usr/bin/env python3\nraise SystemExit(0)\n", encoding="utf-8"
        )

        staging = self.root / "staging"
        (staging / ".ddev").mkdir(parents=True)
        (staging / "public_html" / "wp-content" / "plugins").mkdir(parents=True)
        (staging / "public_html" / "wp-load.php").write_text("<?php\n", encoding="utf-8")
        (staging / "public_html" / "wp-content" / "plugins" / "course-customizer-php8.1").mkdir()

        bin_dir = self.root / "bin"
        bin_dir.mkdir()
        ddev = bin_dir / "ddev"
        ddev.write_text(
            "#!/usr/bin/env bash\n"
            "if [[ \"${1:-}\" == \"describe\" ]]; then\n"
            "  printf '%s\\n' '{\"raw\":{\"status\":\"running\",\"php_version\":\"8.3\","
            "\"services\":{\"web\":{\"status\":\"running\"},"
            "\"db\":{\"status\":\"running\"},\"xhgui\":{\"status\":\"stopped\"}}}}'\n"
            "  exit 0\n"
            "fi\n"
            "exit 0\n",
            encoding="utf-8",
        )
        ddev.chmod(0o755)
        for name in ("just", "php", "npx", "rsync"):
            stub = bin_dir / name
            stub.write_text("#!/usr/bin/env bash\nexit 0\n", encoding="utf-8")
            stub.chmod(0o755)

        self._git("init", "-b", "dev")
        self._git("config", "user.email", "test@example.com")
        self._git("config", "user.name", "Test User")
        self._git("add", ".")
        self._git("commit", "-m", "initial")
        self._git("branch", "main")

        remote = self.root / ".git" / "test-remote.git"
        self._git("init", "--bare", str(remote))
        self._git("remote", "add", "origin", str(remote))
        self._git("push", "-u", "origin", "dev", "main")

    def _snapshot(self) -> dict[str, object]:
        files = {}
        for path in sorted(self.root.rglob("*")):
            if not path.is_file() or ".git" in path.parts:
                continue
            if path.name == "ddev":
                continue
            files[str(path.relative_to(self.root))] = hashlib.sha256(
                path.read_bytes()
            ).hexdigest()
        return {
            "branch": self._git("branch", "--show-current"),
            "head": self._git("rev-parse", "HEAD"),
            "status": self._git("status", "--porcelain", "--untracked-files=normal"),
            "tags": self._git("tag", "--list"),
            "remote": self._git(
                "--git-dir", str(self.root / ".git" / "test-remote.git"), "show-ref"
            ),
            "files": files,
        }

    def test_dry_run_is_default_and_changes_nothing(self) -> None:
        before = self._snapshot()

        result = self._run("v0.4.1-rc1")

        self.assertEqual(0, result.returncode, result.stdout + result.stderr)
        self.assertIn("mode: dry-run", result.stdout)
        self.assertIn("git merge --no-ff dev", result.stdout)
        self.assertIn("git push origin v0.4.1-rc1", result.stdout)
        self.assertIn("dry run complete: no branch, file, tag, or remote write", result.stdout)
        self.assertEqual(before, self._snapshot())

    def test_stable_and_release_candidate_targets_are_accepted(self) -> None:
        for target in ("v0.4.1", "v1.2.3-rc0", "v1.2.3-rc12"):
            with self.subTest(target=target):
                result = self._run(target)
                self.assertEqual(0, result.returncode, result.stdout + result.stderr)
                self.assertIn(f"target tag: {target}", result.stdout)

    def test_malformed_targets_are_rejected(self) -> None:
        for target in (
            "0.4.1",
            "v0.4",
            "v0.4.1-rc",
            "v0.4.1-RC1",
            "v0.4.1-rc.1",
            "v0.4.1-rc01",
            "v0.4.1-beta1",
            "v0.4.1-candidate",
            "v0.4.1-rc1+build.1",
        ):
            with self.subTest(target=target):
                result = self._run(target)
                self.assertNotEqual(0, result.returncode)
                self.assertIn("invalid target", result.stderr)

    def test_existing_local_tag_aborts(self) -> None:
        self._git("tag", "v0.4.1-rc1")

        result = self._run("v0.4.1-rc1")

        self.assertNotEqual(0, result.returncode)
        self.assertIn("target tag already exists locally", result.stderr)

    def test_existing_remote_tag_aborts(self) -> None:
        self._git("push", "origin", "HEAD:refs/tags/v0.4.1-rc1")

        result = self._run("v0.4.1-rc1")

        self.assertNotEqual(0, result.returncode)
        self.assertIn("target tag already exists on origin", result.stderr)

    def test_dirty_worktree_aborts(self) -> None:
        (self.root / "README.md").write_text(README_SOURCE + "\nextra\n", encoding="utf-8")

        result = self._run("v0.4.1-rc1")

        self.assertNotEqual(0, result.returncode)
        self.assertIn("worktree is dirty", result.stderr)

    def test_wrong_branch_aborts(self) -> None:
        self._git("checkout", "main")

        result = self._run("v0.4.1-rc1")

        self.assertNotEqual(0, result.returncode)
        self.assertIn("must start on dev", result.stderr)

    def test_prepare_only_bumps_versions_and_tags_without_pushing(self) -> None:
        remote_before = self._git(
            "--git-dir", str(self.root / ".git" / "test-remote.git"), "rev-parse", "main"
        )

        result = self._run("v0.4.1-rc1", "--prepare-only")

        self.assertEqual(0, result.returncode, result.stdout + result.stderr)
        self.assertIn("prepared locally", result.stdout)
        self.assertIn("no remote write was performed", result.stdout)
        self.assertEqual("main", self._git("branch", "--show-current"))
        self.assertIn("v0.4.1-rc1", self._git("tag", "--list"))
        self.assertIn("0.4.1-rc1", (self.root / "src" / "course-customizer-php8.1.php").read_text())
        readme = (self.root / "README.md").read_text()
        self.assertLess(readme.index("### 0.4.1-rc1"), readme.index("### 0.4.0"))
        self.assertEqual(
            remote_before,
            self._git(
                "--git-dir", str(self.root / ".git" / "test-remote.git"), "rev-parse", "main"
            ),
        )
        remote_tags = self._git(
            "--git-dir", str(self.root / ".git" / "test-remote.git"), "tag", "--list"
        )
        self.assertEqual("", remote_tags)

    def test_release_workflow_marks_only_rc_tags_prerelease(self) -> None:
        workflow = (REPO_ROOT / ".github" / "workflows" / "release.yml").read_text(
            encoding="utf-8"
        )

        self.assertIn(
            "prerelease: ${{ contains(github.ref_name, '-rc') }}",
            workflow,
        )
        self.assertNotRegex(workflow, r"(?m)^\s*prerelease:\s*true\s*$")

    def test_script_has_no_single_release_hardcoding(self) -> None:
        script = (self.root / "workflow-scripts" / "graduate-release.sh").read_text(
            encoding="utf-8"
        )
        self.assertNotIn("0.4.1", script)
        self.assertIn("--prepare-only", script)
        self.assertIn("--push", script)
        self.assertIn("--tag-only", script)
        self.assertNotIn("dev2main", script)
        self.assertNotIn("gh release", script)


if __name__ == "__main__":
    unittest.main()
