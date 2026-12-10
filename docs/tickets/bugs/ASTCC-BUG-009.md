---
id: "ASTCC-BUG-009"
title: "Fix answer validation parity, uninitialized results, and duplicate submissions"
status: "done"
priority: "p1"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary
Client and server validate differently, result values can carry over between rows, and repeated submits create duplicates.

## Evidence
- `src/course-customizer-php8.1.php:327-329` does not initialize `$result_value` per row.
- `src/js/answer-checker-and-save.js:453-498` and `src/includes/class-astcc-utilities.php:47-65` use different TIME/COUNT rules.
- `src/js/answer-checker-and-save.js:516-522` returns true without storing when type/min/max is null.
- `src/js/answer-checker-and-save.js:626-630` treats an empty property map as all-special.
- `src/includes/class-astcc-database-manager.php:373-393` inserts without a transaction or duplicate guard.

## Impact
Inconsistent acceptance, missing answers, stale values inserted, and duplicate result rows.

## Acceptance criteria
- One shared validation contract, enforced server-side.
- `$result_value` initialized per row.
- Empty/missing question properties do not enable submission.
- Duplicate submission is rejected.
- Tests for COUNT, TIME, TEXT boundaries.

## Notes
Server is authoritative; JS is UX only.

## Work log

### 2026-12-10

Acceptance audit before editing. Most criteria were already met by earlier tickets; this
ticket now closes the remaining client-parity and submit-error gaps.

- Shared COUNT/TIME/TEXT contract and server enforcement: covered by `ASTCC-SEC-002`
  (`src/includes/class-astcc-utilities.php:65`,
  `src/course-customizer-php8.1.php:341`).
- Fresh result value per row, with no stale carry-over: covered by `ASTCC-SEC-002`
  (`src/course-customizer-php8.1.php:349`); each answer builds a new `$results[]` row.
- Empty or missing question properties fail closed: covered by `ASTCC-BUG-017`
  (`src/js/answer-checker-and-save.js:166`, `:406`, `:571`).
- Duplicate same-submission rejection and same-ID retry idempotency: covered by
  `ASTCC-SEC-002` (`src/course-customizer-php8.1.php:358`).
- COUNT/TIME/TEXT boundary tests: server cases are in `tests/unit/UtilitiesValidationTest.php`,
  including the `ASTCC-BUG-005` over-24h and bare-seconds cases.

Remaining fixes in this commit:

- Replaced the client TIME regex with `parseTimeAnswerToSeconds()`
  (`src/js/answer-checker-and-save.js:505`), mirroring the server conversion.
  `MM:SS` accepts total minutes above 59 and `HH:MM:SS` accepts hours above 23.
  Minutes and seconds parts stay bounded, malformed input and bare seconds are rejected,
  and the exercise min/max still decides acceptance.
- Removed the artificial `59` cap on the TIME minutes input; seconds remain `0-59`
  (`src/js/answer-checker-and-save.js:318`). Durations above 24 hours can now be entered
  as total minutes.
- Removed `alert()` plus `location.reload()` on submit failure. Failures now show the
  existing visible `#courseCustomizerError` region, keep `validAnswers` and
  `submissionId`, and return `false` (`src/js/answer-checker-and-save.js:634`). A retry
  therefore reuses the same submission ID and the server applies its idempotency rule.
  The in-progress guard still blocks concurrent submits, and handled failures no longer
  rethrow as unhandled rejections.
- Added Node coverage for over-24h TIME with bounds, total-minute format, zero with
  `min` 0, bare-seconds rejection, retry after failure preserving ID/answers without a
  reload, and concurrent-submit suppression. Stale valid answers are still removed for
  invalid or missing properties.

Verification on host PHP 8.5.13:

- `npm run test:js`: 30/30 pass.
- `./tests/vendor/bin/phpunit`: 113 tests, 196 assertions, pass.
- PHPStan: no errors.
- PHPCS: exit 0.
- `python3 scripts/tickets.py roadmap --validate`: OK, 45 tickets.
- `git diff --check`: clean.

Real desktop PHP 8.3 browser verification of the >24h TIME entry and submit-retry flow
remains with main after integration.
