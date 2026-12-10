---
id: "ASTCC-TOOL-002"
title: "Add CI gates, tests, linting, and dependency requirements"
status: "in-progress"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary
There are no tests, no PHPCS/PHPUnit config, no PR CI, and the release workflow has no verification step.

## Evidence
- `.distignore` references `phpcs.xml.dist`, `phpunit.xml.dist`, `tests`, `bin`, and `workflow-scripts` that do not exist.
- `.github/workflows/release.yml` builds and releases without lint/test.
- `src/composer.json` lacks `ext-*` requirements needed by PhpSpreadsheet.
- README claims WordPress 5.0+, but `%i` in `src/includes/class-astcc-database-manager.php:271` needs WP 6.2+.

## Impact
Regressions ship directly; dependencies fail on hosts missing extensions.

## Acceptance criteria
- PHPCS and PHPUnit configs exist and run in CI.
- PR workflow runs `composer validate`, lint, and tests.
- Release workflow requires the checks before zipping.
- `composer.json` declares required PHP extensions and minimum WP/PHP versions.
- README minimums corrected.

## Notes
Start with a minimal smoke test suite.

## Work log

### 2026-12-10

- Integration config now fails on warnings, notices, and deprecations. The bootstrap
  requires `e2e_student` and `e2e_admin`, and every integration test fails instead of
  skipping when a required fixture is missing.
- `IntegrationTestCase` tracks created exercise IDs and deletes related results and the
  exercise in `tearDown()`, including after a failed assertion. Older possible leakage is
  recorded read-only in `tests/integration/STALE-FIXTURES.md`; it was not bulk-deleted
  because this worktree has no Docker access.
- Replaced the impossible redirect-autoload source check: `update_option()` with an
  explicit `false` third argument is now accepted. The migration guard no longer passes
  vacuously and still requires the versioned upgrade to call the schema helpers. The
  BUG-013 guard now allows a count helper instead of requiring one exact regex shape.
  SEC-007 and BUG-013 remain `known-bug` because they are next-release work.
- E2E now asserts exact COUNT and TIME values. The repeated-attempt test makes two real
  submissions, records two distinct `submission_id` values, and asserts `before + 2` with a
  newer result. The debug-log test reads appended bytes and rejects old PII markers
  instead of counting only `course-customizer` lines. The admin report test verifies the
  ZIP/XLSX signature and workbook entries.
- CI now runs source `composer validate` and `composer audit`, `npm audit`, Node, Python,
  roadmap validation, PHPStan, PHPCS, PHPUnit, coverage output, fuzz, and a known-bug
  contract script. Integration and Playwright are explicit self-hosted opt-ins guarded by
  `INTEGRATION_CI_ENABLED` and `E2E_CI_ENABLED`; enabled jobs fail when their prerequisites
  are missing.
- The tag release calls the reusable test workflow first, so a failed preflight cannot
  publish. It unpacks and verifies the artifact, Composer autoload, required files, and PHP
  syntax. A staging activation smoke script and final RC checklist are documented.
- Added `just` recipes and corrected `tests/README.md`; no all-green claim is made for
  staging or an unconfigured self-hosted runner.

Host checks in this worktree:

- PHPUnit default: 143 tests, 327 assertions, OK.
- Known-bug script: 2 expected failures matched their tickets.
- Node: 39 passed. Python: 27 passed. Roadmap validation: OK.
- PHPStan: no errors. PHPCS: clean. PHP syntax: clean.
- Fuzz fixed seed: 50,000 iterations, no crashes.
- `npx playwright test --list`: 24 tests compiled.
- Source `composer validate --strict` and `composer audit --locked`: valid, no advisories.
- `npm audit --audit-level=high`: 0 vulnerabilities.
- Release archive verifier passed against a locally assembled artifact.

Remaining real staging verification (not run here; Docker access is unavailable and the
staging project is owned by the main session):

- Run the integration suite with the new fail-on settings and confirm required fixtures.
- Inspect the read-only stale-fixture audit, then delete confirmed test leakage.
- Run Playwright with real staging auth, including the exact-value and XLSX checks.
- Execute the tag/release workflow or run the documented final RC checklist if no
  self-hosted runner is configured.

Review fixes:

- E2E now depends on both `unit` and `integration`. It runs only after a successful
  integration run, or when integration was intentionally disabled, so the two
  self-hosted suites never mutate the same staging database concurrently.
- Activation smoke now finds the active original plugin from
  `wp plugin list --status=active`, with `ASTCC_ORIGINAL_PLUGIN` overriding the default
  `course-customizer-php8.1/course-customizer-php8.1.php`. It deactivates the original
  before activating the artifact. Cleanup restores the original first, then deactivates
  the artifact, then removes the copied plugin and temp files. Cleanup failures are
  reported and make the script exit non-zero; it never reports success with the original
  plugin inactive.
- Activation smoke calls the shared `tests/fixtures/require-staging.php` runtime guard,
  including `ASTCC_TEST_ALLOWED_HOSTS`, before any plugin activation write. The README
  documents the exact lifecycle and override.
- Added `tests/unit/ReleaseScriptsTest.php`: shell/PHP syntax checks and source assertions
  for the original-plugin discovery, host guard, restoration ordering, non-hidden cleanup
  failures, and serialized E2E dependency.

This ticket is left `in-progress` until those real staging checks pass.
