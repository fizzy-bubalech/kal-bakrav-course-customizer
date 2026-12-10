---
id: "ASTCC-SEC-002"
title: "Add capability check and server-side validation to save_quiz_results"
status: "done"
priority: "p0"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary
`save_quiz_results` trusts client data. Any logged-in user can submit arbitrary answers for any exercise.

## Evidence
- `src/course-customizer-php8.1.php:280-338` has nonce and login checks only.
- `src/course-customizer-php8.1.php:327-329` leaves `$result_value` uninitialized and accepts any type.
- `src/includes/class-astcc-utilities.php:47-65` is the validation logic that is not used server-side on save.

## Impact
Data integrity and privilege bypass. Users can write arbitrary results, including values outside exercise min/max.

## Acceptance criteria
- `current_user_can()` check with an appropriate capability.
- Server validates exercise type, min/max, and text length before insert.
- Unknown `exercise_type` is rejected; `$result_value` is initialized per row.
- Invalid or missing answers do not insert partial rows.
- Duplicate submission is rejected or de-duplicated.
- Tests cover valid, invalid, out-of-range, and unknown-type payloads.

## Notes
Client-side validation in `src/js/answer-checker-and-save.js` is not a security boundary.

Attempt contract: a legitimate new attempt uses a new `submission_id` and appends rows.
Retrying the same ID is idempotent. Browser double-click locking is only optimization; an atomic,
non-autoloaded option claim is the server authority. Locks expire through a scheduled daily
cleanup, and rollback deletes the processing lock.

## Work log

### 2026-12-10

- Added `read` capability, LearnDash entitlement, and LearnDash progression checks.
- Verified `learndash_get_quiz_questions()` returns `[question_post_id => question_pro_id]`.
- The endpoint now rejects empty/scalar JSON, foreign questions, invalid submission IDs,
  unknown types, arrays, and values outside per-exercise bounds before any write.
- Added one shared COUNT/TIME/TEXT normalizer, safe MM:SS/HH:MM:SS conversion, atomic
  multi-row transactions, and same-submission idempotency.
- Browser submissions now include quiz and submission IDs and suppress concurrent clicks.
- Integration coverage now captures exact JSON errors and verifies one-row persistence on
  retry, rollback after second-row failure, and zero writes on rejection.
- Fuzzing 50,000 iterations/150,000 calls reports no crashes; all four old crash baselines
  were removed. Unit validation tests and PHPStan pass on host PHP 8.5.13.
- Real ddev PHP 8.3.37 integration passed: 15 tests, 63 assertions, including exact errors,
  authorization, range rejection, rollback, and same-ID retry persistence.
- Real desktop Chromium COUNT, TIME, invalid-answer, and new-attempt quiz flows all passed.
- Updated the behavior contract to distinguish legitimate attempts from same-ID retries.
