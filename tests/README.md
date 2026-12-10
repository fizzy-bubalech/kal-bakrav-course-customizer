# Test suite

Contract source of truth: the maintainer's answers recorded in this session.
Assertions encode intent, not current behaviour. Tests for known bugs are grouped
`known-bug` and excluded from the default run.

## Layers

| Layer | Command | Needs |
|---|---|---|
| Unit | `./tests/vendor/bin/phpunit` | PHP 8.3+, nothing else |
| Frontend JS | `npm run test:js` | Node 22+, no install step |
| Known bugs | `./tests/vendor/bin/phpunit --group known-bug` | same; failures are expected |
| Fuzz (fast) | `php tests/fuzz/fuzz.php` | same |
| Fuzz (long) | `php tests/fuzz/fuzz.php --iterations=1000000` | same |
| E2E | `npx playwright test` | ddev staging + `playwright/.env` |
| Syntax | `ddev exec php -l <changed file>` | ddev running |
| PHPStan | `./tests/vendor/bin/phpstan analyse --memory-limit=1G` | tests vendor |
| PHPCS | `./tests/vendor/bin/phpcs --standard=phpcs.xml.dist -n` | tests vendor |
| Source policy | `./tests/vendor/bin/phpunit --group known-bug` | tests vendor |
| Integration | `ddev exec bash tests/integration/run.sh` | staging site running |
| Accessibility | `npx playwright test --project=student-desktop a11y` | staging + auth |

Install once:

```bash
php src/composer.phar install --working-dir=tests
npm install
npx playwright install chromium
```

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
They now stop before WordPress loads or SQL executes unless all required safety settings pass:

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

```bash
cd ~/Projects/kalbakrav.co.il
ddev exec bash -lc 'ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 WP_ENVIRONMENT_TYPE=staging \
  bash /home/ast/Projects/kal-bakrav-course-customizer/tests/integration/run.sh'
ddev exec bash -lc 'ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 WP_ENVIRONMENT_TYPE=staging \
  bash /home/ast/Projects/kal-bakrav-course-customizer/tests/integration/run.sh --group known-bug'
```

Covers: environment sanity, table existence, `add_exercise` column persistence,
`update_exercise_min`, `add_column` idempotency, versioned schema upgrade and
no per-request schema queries (BUG-004), malformed `quizData`, foreign question ids,
and latest-result selection including the date tiebreak. It creates and deletes its
own fixture exercises and result rows.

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
  dependency-checked exercise delete, opt-in uninstall. Each is grouped `known-bug`
  with its ticket until fixed.

## Known-bug tests

`phpunit.xml.dist` excludes the `known-bug` group. Run it explicitly to see what
is still broken; every such test names its ticket in a `@see` annotation. A fix is
done when the test starts passing and the group annotation can be removed.

Fuzz crashes are baselined in `tests/fuzz/known-crashes.txt`, one signature per
line with the owning ticket in a comment. Remove entries as tickets are fixed; an
unlisted crash fails the run.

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
- Specs skip themselves when their environment variables are missing.
- Prod E2E is intentionally not automated. Prod verification stays human.
- Selectors were written from the plugin and LearnDash markup. Calibrate with
  `npx playwright codegen` if LearnDash changes its DOM.
