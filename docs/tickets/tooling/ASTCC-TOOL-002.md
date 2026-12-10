---
id: "ASTCC-TOOL-002"
title: "Add CI gates, tests, linting, and dependency requirements"
status: "done"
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

Real-browser isolation correction:

- Full Playwright run: 24 tests, 6 passed, 7 skipped, 11 failed. Failures showed
  `.wpProQuiz_content` absent and LearnDash saying one attempt was already used, not a
  product mapping fatal. Existing staging `e2e_student` statistic references were deleted
  between tests, but `_sfwd-quizzes` could reappear with a partial finished reference,
  matching a reset/commit race.
- `completeQuiz()` now starts response waits before the finish click and waits for the
  custom `save_quiz_results` response, the native `ld_adv_quiz_pro_ajax` check, and the
  native `wp_pro_quiz_completed_quiz` completion. It verifies the custom save JSON
  succeeded and both native responses were HTTP-ok. It no longer returns immediately
  after the click.
- `resetQuizAttempts()` remains limited to the dedicated fixture user (`E2E_STUDENT_USER`,
  also in `E2E_FIXTURE_USERS`). It now verifies zero remaining statistic rows, statistic
  references, quiz/lesson activity, and `_sfwd-quizzes` / `_sfwd-course_progress`
  metadata, and requires the direct PHP object-cache probe to prove the uPress drop-in is
  active, a value survives a separate process, and that process flushes it. No repeats
  setting or global attempt wipe was added.
- SEC-002 same-ID retry semantics and the two legitimate attempt spec are unchanged. The
  two-attempt test still records distinct submission IDs and asserts `before + 2`.
- Host evidence after the correction: Node 39 passed; `npx playwright test --list` listed
  all 24 tests; PHPUnit and static checks remain green.
- Main must rerun the real browser suite on the isolated worktree after integration. This
  ticket stays `in-progress` until that full browser pass, not merely the host/list checks.

Default-cache probe correction:

- Review found the first probe used `wp eval` / `wp cache flush`. The uPress drop-in
  disables itself when `$_SERVER['argv']` is non-empty, so that probe exercised the
  default in-memory cache and could pass without flushing Memcached.
- Added `tests/fixtures/object-cache-probe.php`, invoked directly with
  `ddev exec php` rather than `wp eval`. It sets `$_SERVER['argv'] = []` before
  `require wp-load.php`, requires `wp_using_ext_object_cache()` in every process, sets a
  probe, reads it from a separate process, flushes through the real backend, and requires
  the next process to see it cleared.
- Added source tests for argv ordering, the external-cache requirement, direct-PHP
  invocation, and absence of the old `wp eval` / `wp cache flush` probe paths.

Release archive correction:

- The tag workflow used `rsync --exclude='vendor'`, which excludes every nested
  `vendor` directory. That dropped first-party `admin/vendor/dual-listbox` and
  `js/vendor/chart.js` from the artifact.
- Changed the exclusion to root-anchored `--exclude='/vendor/'`, so only the root
  `src/vendor` Composer directory is removed and reinstalled later.
- Added a release source assertion and a real `rsync` fixture test proving the root
  Composer vendor is excluded while both first-party nested vendor assets survive.
  The existing archive verifier already requires `js/vendor/chart.js/chart.min.js` and
  `admin/vendor/dual-listbox/dual-listbox.js`.

Merge-resolution regression:

- The primary conflict resolution dropped the `assertNoRowsLeft()` definition from
  `playwright/helpers/db.ts` while keeping its calls. That branch would fail while
  loading/checking the Playwright helper, before a quiz submission, so it could not
  create partial result rows.
- The isolated branch still contains the definition immediately before
  `resetQuizAttempts()`, matching the committed helper contract. Added a regression test
  that enumerates the required db/quiz helpers, requires `assertNoRowsLeft()` to exist,
  and requires it before `resetQuizAttempts()`. No runtime behavior changed.

Real-probe flush return correction:

- Direct probe still reported a false negative on staging: the uPress
  `WP_Object_Cache::flush()` combines `Memcache::flush()` results with `$ret &= ...`
  and returns integer `1` on success, not boolean `true`.
- `tests/fixtures/object-cache-probe.php` now uses `if (!wp_cache_flush())`, so uPress
  integer `1` passes while `false` still fails. `wp_using_ext_object_cache()` remains
  required, and the cross-process set/get/flush/get proof is unchanged. Raw
  `Memcache::flush()` and the real drop-in path were confirmed true during review.
- Added a source assertion accepting uPress integer success and rejecting the old strict
  identity check. The staging reset failures were false negatives, not product failures.

Latest real-browser corrections:

- Two-attempt spec: the first submit passed, but the second could not open because
  LearnDash `repeat=1` was still set. Added `resetQuizAttempts(user)` between the two
  legitimate attempts. It resets only the fixture user's LearnDash attempt state and
  leaves custom `ini_results` untouched, so the contract stays `before + 2` with two
  distinct submission IDs. Separate testcases and a second attempt in one testcase both
  need that reset.
- Mixed ordinary-question spec: staging showed custom `save_quiz_results` success and
  native `ld_adv_quiz_pro_ajax` HTTP 200, but no `wp_pro_quiz_completed_quiz`. LearnDash
  iterates `.wpProQuiz_list` direct children for `checkQuestion`/finish; the injected
  clone was inside that list, so native check processed the same question twice. The
  synthetic node now sits outside the native list while the plugin still sees it via
  `.wpProQuiz_listItem`. The native completion wait remains required rather than being
  removed or replaced with a sleep/imprecise API.
- Added an assertion that the synthetic ordinary question is outside
  `.wpProQuiz_list`; the reset and completion anti-race checks are unchanged.

Mobile initialization race:

- Real browser evidence: desktop cases passed, but mobile second attempt reached
  `completeQuiz()` before `CourseCustomizer.initialized` was true. The submit button
  stayed disabled and TIME double-boxes showed `00`; the property/type request could
  still save a valid row once the continue helper resumed. This is a test timing race,
  not a product validation failure.
- `openQuiz()` and `completeQuiz()` now wait with `page.waitForFunction` for
  `window.CourseCustomizer?.initialized === true` before filling answers. This is the
  plugin's actual initialization state, not an arbitrary sleep. Initialization failure
  now times out with a useful error instead of a false disabled-button/`00` failure.
- Native completion wait and all retry/reset assertions remain unchanged. Main should run
  the mobile two-attempt case twice for flake confirmation, then the full E2E suite.

This ticket is left `in-progress` until those real staging checks pass.

### 2026-12-10: final staging verification and closeout

Staging checks passed in the primary checkout. The earlier `in-progress` hold is closed.

- Integration suite: 66 tests, 433 assertions, on PHP 8.3.37 with
  `failOnWarning`, `failOnNotice`, and `failOnDeprecation` all true. Required
  `e2e_student` and `e2e_admin` fixtures were present.
- Full Playwright suite: 17 passed, 7 intentional skips. The skips are the optional
  results-table path and the orphan `fixme`. Every desktop and mobile functional case
  passed. The mobile two-attempt case passed twice in a row, which verifies the
  initialization-race fix rather than hiding it.
- `just test` passed, and the known-bug contract reported its 2 expected failures,
  matching SEC-007 and BUG-013.
- Release artifact was built with the exact documented `rsync`/zip workflow. Both
  first-party nested assets were present: `js/vendor/chart.js` and
  `admin/vendor/dual-listbox`. The ZIP and embedded XLSX passed signature and entry
  verification.
- Staging activation smoke restored and confirmed the original
  `course-customizer-php8.1` plugin as active afterward. No `astcc-release-smoke`
  artifact remains.
- Stale `fixture_ret` rows were deleted only after explicit user approval. Cleanup
  recovered exactly these six exercise IDs: 31, 34, 37, 40, 43, 46. Post-delete audit
  shows zero stale fixtures, with 15 exercises and 3593 result rows intact.
  `tests/integration/STALE-FIXTURES.md` now records the actual deletion instead of a
  pending audit.
- The Standard version guard target `v0.4.0` was not bumped. No tag was created or
  pushed. No remote GitHub test run was claimed: an optional self-hosted runner is
  absent, and the local/staging results above are the evidence.
- Final RC checklist is documented in `tests/README.md`. `INDEX.md` and
  `roadmap --validate` are regenerated and green for this closeout.

Acceptance criteria are met. Marked `done`.
