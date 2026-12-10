# Test suite

Contract source of truth: the maintainer's answers recorded in this session.
Assertions encode intent, not current behaviour. Tests for known bugs are grouped
`known-bug` and excluded from the default run. A green host run does not prove the
staging integration or E2E suite ran; those layers need a configured site.

## Layers

| Layer | Command | Needs |
|---|---|---|
| Unit + static | `just test-unit` | PHP 8.3+, tests vendor |
| Frontend JS | `just test-node` | Node 22+, no install step |
| Python tooling | `just test-python` | Python 3 |
| Roadmap | `just test-roadmap` | Python 3 |
| PHPStan / PHPCS | `just test-static` | tests vendor |
| Fuzz (fast) | `just test-fuzz` | PHP 8.3+ |
| Fuzz (long) | `php tests/fuzz/fuzz.php --iterations=1000000` | PHP 8.3+ |
| Known bugs | `just test-known-bugs` | tests vendor; failures must match ticket list |
| Integration | `just test-integration` | ddev staging running |
| E2E | `just test-e2e` | ddev staging + `playwright/.env` |
| Accessibility | `npx playwright test --project=student-desktop a11y` | staging + auth |
| Release archive | `just release-verify <zip>` | PHP 8.3+, unzip |
| Host checks | `just test` | all host-only prerequisites above |

Install once:

```bash
php src/composer.phar install --working-dir=tests
npm ci
npx playwright install chromium
```

Source dependency checks used by CI:

```bash
composer validate --strict --no-check-publish --working-dir=src
composer audit --locked --no-interaction --working-dir=src
npm audit --audit-level=high
```

## CI gates

`.github/workflows/tests.yml` runs the default host checks on `ubuntu-latest`:
PHP syntax, source `composer validate` and `composer audit`, Node tests and `npm audit`,
Python ticket tests, roadmap validation, PHPStan, PHPCS, PHPUnit, the known-bug ticket
contract, coverage output without a fake threshold, and both fuzz settings.
The default suite excludes the `known-bug` group, but CI still runs that group through
`tests/scripts/run-known-bugs.sh`. The script fails on an unexpected failure, a skipped
known-bug test, a known-bug test that unexpectedly passes, or a crash. It is not masked
with `|| true`.

The integration and E2E jobs cannot run on `ubuntu-latest` because they need the real
ddev staging site, `newgrp`, and Playwright auth. They are explicit self-hosted opt-ins:

| Variable | Enables | Runner requirements |
|---|---|---|
| `INTEGRATION_CI_ENABLED=true` | Integration job | `[self-hosted, linux]`, PHP 8.3+, staging `WP_ROOT` in `INTEGRATION_WP_ROOT` |
| `E2E_CI_ENABLED=true` | Playwright job | `[self-hosted, linux]`, Node 22+, ddev, `newgrp docker`, staging secrets/vars below |

When either variable is `true`, a preflight step fails if the required environment or
credentials are missing. A skipped opt-in job is visible in the workflow; it is not
reported as a passing staging run. Do not put credentials in repository files or logs.
The E2E job reads `E2E_STUDENT_USER`, `E2E_STUDENT_PASS`, `E2E_ADMIN_USER`, and
`E2E_ADMIN_PASS` from secrets, and the base URL, quiz path, exercise IDs, report exercise
list, allowed hosts, and fixture users from repository variables.

Integration and E2E share one staging database. E2E depends on the integration job and
runs only when integration succeeded or was intentionally disabled, so the two suites
never mutate staging concurrently.

If no self-hosted runner is configured, leave both opt-ins false and run the equivalent
commands locally. Use the final RC checklist below before a production release.

## AJAX permission policy

Every AJAX handler checks capability on each invocation. The nonce proves request
intent; it is not authorization.

- Student quiz endpoints (`ajax_validate_quiz_answers`, `save_quiz_results`,
  `get_db_variables`, `get_questions_is_time`,
  `get_questions_exercise_properties`) require `read`. `save_quiz_results` also
  keeps the ASTCC-SEC-002 quiz entitlement and LearnDash progression checks.
- Admin filtered-results and delete-result endpoints require `manage_options`.
  Denial returns HTTP 403 with
  `{"success":false,"data":{"message":"Unauthorized"}}` and no result rows.
- Admin inline edit keeps its existing `manage_options` check.
- No `wp_ajax_nopriv_*` handler is registered. The public user-results shortcode
  still renders only for a logged-in user because its AJAX handler rejects a
  logged-out request at runtime.

## Destructive-test safety

Integration, fixture, snapshot, and Playwright database helpers mutate a real WordPress site.
They stop before WordPress loads or SQL executes unless all required safety settings pass:

- `ASTCC_ALLOW_DESTRUCTIVE_TESTS=1`
- `WP_ENVIRONMENT_TYPE=local` or `staging`
- `E2E_BASE_URL` and `home_url()` match `ASTCC_TEST_ALLOWED_HOSTS`
- Integration `WP_ROOT` matches `ASTCC_EXPECTED_WP_ROOT`
- All mutated accounts appear in `E2E_FIXTURE_USERS`

Defaults allow only `kalbakrav-co-il.ddev.site`, `/var/www/html/public_html`, and
`e2e_student,e2e_admin`. Do not add a production hostname or real learner to bypass a failure.
Start with new fixture accounts instead. Existing local fixture usernames can be listed explicitly
in `E2E_FIXTURE_USERS` after verifying that they have no real student data.

Seed the staging accounts (staging only, never production):

```bash
cd ~/Projects/kalbakrav.co.il
ddev exec bash -lc 'cd /var/www/html/public_html && \
  ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 WP_ENVIRONMENT_TYPE=staging \
  ASTCC_TEST_ALLOWED_HOSTS=kalbakrav-co-il.ddev.site \
  E2E_FIXTURE_USERS=e2e_student,e2e_admin E2E_STUDENT_PASS="..." \
  E2E_ADMIN_PASS="..." E2E_COURSE_ID=14265 \
  wp eval-file /home/ast/Projects/kal-bakrav-course-customizer/tests/fixtures/seed.php'
```

Run E2E with the environment loaded:

```bash
set -a; . playwright/.env; set +a
npx playwright test
```

## Behaviour contract

- COUNT: integer inside the exercise `min..max`; zero allowed when `min` is 0.
- TIME: `MM:SS` from the two UI boxes; stored as total seconds; bounds are the
  exercise `min`/`max` in seconds; bare seconds are rejected as ambiguous.
- TEXT: tags stripped, length `<= max` (the exercise states the limit).
- Invalid, empty, cross-quiz, or out-of-range answers must be rejected server-side before any insert.
- Every answer is checked against its exercise type and inclusive `min..max` bounds.
- Saving requires the quiz post ID, course/resource access, LearnDash progression access,
  and question Pro IDs from that quiz's supported LearnDash mapping.
- Legitimate new attempts use a new `submission_id` and insert new rows. A retry with the
  same `submission_id` is idempotent and never inserts another row. Current result =
  latest `result_date`, tie broken by higher `result_id`.
- Multi-row inserts are transactional. Failed inserts release the processing lock for retry.
- Logged out or invalid nonce: rejection, nothing written.
- Admin inline edit enforces `min <= max`. Exercise delete asks for confirmation.
- Report shows "user deleted" for orphaned results instead of crashing.
- Uninstall offers keep-data vs remove-data.
- Expression errors surface to the client. Rounding is to whole numbers.

## Integration suite

Runs inside the ddev web container against the real WordPress, MariaDB, and LearnDash,
not the WP test library. This gives production parity (PHP 8.3, object cache, real
tables) at the cost of touching the staging database.

`phpunit.integration.xml` treats warnings, notices, and deprecations as failures. The
bootstrap also requires the `e2e_student` and `e2e_admin` fixture users; a missing
fixture fails the run instead of skipping tests.

```bash
cd ~/Projects/kalbakrav.co.il
ddev exec bash -lc 'REPO=/home/ast/Projects/kal-bakrav-course-customizer \
  ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 WP_ENVIRONMENT_TYPE=staging \
  bash /home/ast/Projects/kal-bakrav-course-customizer/tests/integration/run.sh'
ddev exec bash -lc 'REPO=/home/ast/Projects/kal-bakrav-course-customizer \
  ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 WP_ENVIRONMENT_TYPE=staging \
  bash /home/ast/Projects/kal-bakrav-course-customizer/tests/integration/run.sh --group known-bug'
```

Covers: environment sanity, table existence, `add_exercise` column persistence,
`update_exercise_min`, `add_column` idempotency, versioned schema upgrade and
no per-request schema queries (BUG-004), malformed `quizData`, foreign question ids,
latest-result selection including the date tiebreak, and a real PhpSpreadsheet workbook
round trip in [`tests/integration/ReportsTest.php`](integration/ReportsTest.php).

`IntegrationTestCase` tracks every exercise it creates and removes its result rows and the
exercise in `tearDown()`, so a failing test cannot leak a new fixture. Older fixtures from
before this tracking are not bulk-deleted by the test suite. See
[`integration/STALE-FIXTURES.md`](integration/STALE-FIXTURES.md) for the read-only audit
query; the main session inspects and deletes any real leakage on staging.

Fixtures and snapshots:

```bash
cd ~/Projects/kalbakrav.co.il
ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 bash \
  /home/ast/Projects/kal-bakrav-course-customizer/tests/fixtures/snapshot.sh create e2e-baseline
set -a; . /home/ast/Projects/kal-bakrav-course-customizer/playwright/.env; set +a
E2E_RESET_SNAPSHOT=1 npx playwright test   # restore before a run
```

## Static analysis

- `phpstan.neon` runs level 5 with WordPress stubs. `phpstan-baseline.neon` records the
  65 errors that exist today; new errors fail CI. Shrink the baseline as tickets land.
- `phpcs.xml.dist` runs PHPCompatibility for PHP 8.3 only, vendor excluded.
- `tests/static/SourcePolicyTest.php` encodes rules as tests: no request logging, no
  debug HTML comments, no `nopriv` AJAX, qualified `WP_Error`,
  no per-request migrations, no autoloaded redirect option, stateful activation notice,
  dependency-checked exercise delete, opt-in uninstall. Tests without a live-behaviour
  equivalent are grouped `known-bug` with their ticket until fixed.

## Known-bug tests

`phpunit.xml.dist` excludes the `known-bug` group. Run `just test-known-bugs` to execute it
and validate the expected-failure contract. Every such test names its ticket in a `@see`
annotation. A fix is done when the test starts passing and the group annotation can be
removed. Do not add a test to the expected list just to make CI green.

Fuzz crashes are baselined in `tests/fuzz/known-crashes.txt`, one signature per
line with the owning ticket in a comment. Remove entries as tickets are fixed; an
unlisted crash fails the run.

## Release verification

The tag workflow calls the test workflow first. The release job cannot publish when any
test preflight job fails.

Tag and source versions are a hard gate. `tests/release/check_version.py <tag>` accepts
lowercase exact SemVer with a `v` prefix: `v<MAJOR.MINOR.PATCH>` for a stable release and
`v<MAJOR.MINOR.PATCH>-rc<N>` for release candidate `N`, where `N` is a nonnegative integer
without leading zeros. Other prerelease labels, missing RC numbers, uppercase `RC`, and
build metadata are rejected. The guard matches the full tag version, including any `-rcN`
suffix, against the `Version:` header and `COURSE_CUSTOMIZER_VERSION` constant in
`src/course-customizer-php8.1.php`, the `Plugin Name: Course Customizer` header, and the
topmost `README.md` changelog heading. The tag release runs it before building the ZIP, so
a mismatch fails the job with no artifact.

After building the ZIP the job unpacks the artifact and runs
`tests/release/verify-archive.sh`, which checks:

- the required plugin, admin, JS, vendor, README, and LICENSE files exist;
- only the root `src/vendor` Composer directory is excluded; first-party
  `admin/vendor/dual-listbox` and `js/vendor/chart.js` assets stay in the archive;
- development files did not leak into the archive;
- Composer autoload loads PhpSpreadsheet and ExpressionLanguage;
- every PHP file in the artifact passes `php -l`.

The workflow cannot run a real WordPress activation on `ubuntu-latest`. For a release
candidate, run the optional staging activation smoke manually:

```bash
ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 WP_ENVIRONMENT_TYPE=staging \
  WP_ROOT=/var/www/html/public_html \
  ASTCC_EXPECTED_WP_ROOT=/var/www/html/public_html \
  ASTCC_TEST_ALLOWED_HOSTS=kalbakrav-co-il.ddev.site \
  bash tests/release/activation-smoke.sh course-customizer-php8.1.zip
```

Override `ASTCC_ORIGINAL_PLUGIN` when the staging active plugin basename differs from
`course-customizer-php8.1/course-customizer-php8.1.php`.

Activation smoke lifecycle:

1. Before writing, it checks the destructive-test opt-in, root, environment, archive, the
   shared `require-staging.php` host allow-list, and the active plugin list.
2. It finds the original plugin in `wp plugin list --status=active`, deactivates it, copies
   the artifact to a unique plugin folder, activates it, and verifies it is active.
3. On every exit path, cleanup first reactivates the original plugin (using
   `--skip-plugins` so the still-active artifact is not loaded), then deactivates the
   artifact, then removes the copied folder and temp directory.
4. A failed original reactivation is reported and makes the script exit non-zero. Cleanup
   never reports success while the original plugin is inactive. It touches only the
   original plugin and its own artifact folder; other plugins are not removed.
5. The source test `tests/unit/ReleaseScriptsTest.php` checks shell syntax and the
   lifecycle ordering without a live site.

Report downloads are verified as real XLSX ZIP containers by signature and workbook
entries, not only by filename. The integration workbook round trip is the authoritative
content check.

## E2E notes

Observed quiz DOM (LearnDash 4.22 + Elementor quiz widget, staging quiz 14339):

- all questions render at once inside `.wpProQuiz_listItem`
- the only visible action is `input.wpProQuiz_button[name="checkSingle"]`
  (value `סיים מבדק`); it starts `disabled`
- LearnDash enables it when every answer validates
- the plugin adds `#confirmCheckbox` and keeps `pointer-events: none` until it is
  checked, so the spec checks it and then performs a real click
- question types on the fixture quiz: COUNT textarea (`question_62_164`),
  TIME via `.time-minutes-input`/`.time-seconds-input` (`question_62_216`),
  TEXT via radios (`.wpProQuiz_questionInput`, `question_62_217`)
- answers map to exercises 10 (COUNT), 12 (TIME), 18 (TEXT)
- the staging quiz has no ordinary questions, so the mixed-question test
  (`ASTCC-BUG-017`) augments the `get_questions_exercise_properties` response
  with Pro ID 999999 and clones an ordinary `.wpProQuiz_listItem` in the
  browser. Real LearnDash question records are never changed.

- Auth is generated by `playwright/global-setup.ts` against the real login form.
- Assertions hit the database through `ddev wp db query`, so a passing UI test
  also proves the row exists.
- COUNT and TIME specs assert the exact stored value from `E2E_COUNT_ANSWER` and the
  parsed `E2E_TIME_ANSWER`. The repeated-attempt spec performs two real submissions,
  records two distinct `submission_id` values, and asserts `before + 2`. LearnDash
  `repeat=1` still requires a reset between the two attempts; the spec resets only the
  fixture user's LearnDash attempt state, never the custom `ini_results` rows. Separate
  testcases and a second attempt inside one testcase both need that reset.
- The mixed-question spec injects its synthetic ordinary question outside LearnDash's
  native `.wpProQuiz_list`. Keeping it inside makes native `checkAnswers` process the
  same question twice and can prevent `sendCompletedQuiz`; the test still exercises the
  plugin's ordinary-question path while leaving the native completion lifecycle intact.
- `openQuiz()`/`completeQuiz()` wait for `window.CourseCustomizer.initialized === true`
  before filling answers. This is the plugin's real initialization state, not a sleep:
  TIME inputs and submit handlers are not reliable before it. A failed init now times out
  instead of producing a false disabled-button or `00` shape failure.
- `completeQuiz()` waits for the custom `save_quiz_results` response plus LearnDash's
  native `ld_adv_quiz_pro_ajax` check and `wp_pro_quiz_completed_quiz` completion
  responses. It does not return while LearnDash is still committing `_sfwd-quizzes`.
- `resetQuizAttempts()` is limited to the dedicated fixture user. It verifies that
  statistic rows, statistic references, quiz/lesson activity, and `_sfwd-quizzes` /
  `_sfwd-course_progress` metadata are gone. It then runs the direct PHP probe in
  `tests/fixtures/object-cache-probe.php`, which clears `$_SERVER['argv']` before
  `wp-load.php` so the uPress drop-in is active, requires
  `wp_using_ext_object_cache()`, proves set/get survives a separate process, flushes,
  and requires the next process to see the key gone. A residual write, default-cache
  fallback, failed flush, or stale probe fails the setup instead of pretending the retry
  cap is a product bug.
- The debug-log spec compares byte offsets and checks the appended content for old PII
  markers instead of counting only `course-customizer` lines.
- Specs for optional pages skip themselves when their environment variables are missing.
  The CI E2E job preflights all required values before Playwright starts.
- Prod E2E is intentionally not automated. Prod verification stays human.
- Selectors were written from the plugin and LearnDash markup. Calibrate with
  `npx playwright codegen` if LearnDash changes its DOM.

## Final RC checklist without a self-hosted runner

1. Start local ddev staging and run `just sync` so the staging plugin copy matches this
   checkout. The sync recipe refuses a symlink at the destination.
2. Seed `e2e_student` and `e2e_admin`, then run `just test`, `just test-known-bugs`.
3. Run `just test-integration` with `ASTCC_ALLOW_DESTRUCTIVE_TESTS=1`.
4. Load `playwright/.env` and run `just test-e2e`; keep the auth artifacts local.
5. After the green verification above, run the graduation helper with the target tag,
   for example `workflow-scripts/graduate-release.sh vX.Y.Z-rcN`. The default is a
   read-only dry run. `--prepare-only` performs the local merge, sets `Version:`,
   `COURSE_CUSTOMIZER_VERSION`, and the topmost `README.md` changelog heading to the
   exact target version, commits, re-runs the checks, verifies the ZIP, and creates the
   annotated tag. It never pushes.
6. Publishing requires the user to pass `--push` explicitly. The helper re-checks the
   target tag locally and remotely, pushes `main` and the tag only after every check
   passes, then fast-forwards `dev` to `main` with `git merge --ff-only main` and pushes
   `dev`. It calls no publication API and never moves an existing tag. The existing
   tag-triggered workflow runs the test preflight, re-checks tag/source consistency,
   builds and verifies the ZIP, and publishes the release. Do not build or upload a
   second artifact by hand.
7. After the user publishes, inspect the GitHub release with
   `gh release view <tag> --json isPrerelease,isDraft,assets`. The tag workflow sets
   `prerelease: ${{ contains(github.ref_name, '-rc') }}`, so an RC tag must report
   `isPrerelease: true`, a stable tag must report `false`, and no draft may remain.
8. Optionally download the published ZIP and run the staging activation smoke above.
9. Confirm no destructive command ran against production and no credential was written
   to the repository, ticket, or CI log.
