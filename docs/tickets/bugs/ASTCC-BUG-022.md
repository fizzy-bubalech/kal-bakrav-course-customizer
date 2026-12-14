---
id: "ASTCC-BUG-022"
title: "Allow shared-course and free-form quiz submissions in save_quiz_results"
status: "done"
priority: "p0"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-14"
updated: "2026-12-14"
---
## Summary

Students enrolled only in a secondary LearnDash shared-steps course receive HTTP 403
(`Quiz access denied`) from `save_quiz_results()` when submitting a מבדק, while LearnDash's
native completion handler still finishes the quiz and consumes their single attempt.
Separately, `save_quiz_results()` enforces `learndash_is_quiz_accessable()` unconditionally,
even for courses configured with free-form progression.

## Evidence

- `src/course-customizer-php8.1.php:335-340` calls `sfwd_lms_has_access($quiz_id, $user_id)`
  and `learndash_is_quiz_accessable($user_id, $quiz)` without passing a `$course_id` and
  without checking all courses associated with the quiz.
- `src/js/answer-checker-and-save.js:645-651` sends `quiz_id`, `quizData`, `submission_id`,
  and `nonce` to `admin-ajax.php`, with no `course_id` parameter.
- On staging (mirroring production), LearnDash `shared_steps` is enabled (`yes`), and 11 of
  17 tracked מבדקים belong to multiple courses (primary plus one or more secondary courses,
  including all `מקוצרת` programs and `quiz=1366` shared across primary course `2988` and
  secondary courses `1504` and `6182`).
- During `admin-ajax.php`, `learndash_get_course_id($quiz_id)` has no `sfwd-courses` query
  var or `$_POST['course_id']` and falls back to `get_post_meta($quiz_id, 'course_id', true)`
  (primary course only).
- Verified live on staging for a user enrolled only in secondary course `1504` submitting
  `quiz=1366`: `sfwd_lms_has_access(1366, $user_id)` returns `false`, whereas
  `sfwd_lms_has_access(1504, $user_id)` returns `true` and
  `learndash_is_quiz_accessable($user_id, $quiz, false, 1504)` returns `1`.
- LearnDash itself gates `learndash_is_quiz_accessable($user_id, $quiz, false, $course_id)`
  behind `learndash_lesson_progression_enabled($course_id)` (`ld_quiz.php:149`). Calling it
  unconditionally breaks free-form courses such as `quiz=3044` (`2979`/`6744`) whenever
  prior steps are incomplete.

## Impact

Every student enrolled only in a secondary shared-steps course (including all students in
the `יום סיירות` courses `1504`/`6182` and all `מקוצרת` courses — 257 enrollments in the
staging snapshot) loses their מבדק results on `v0.4.1-rc1` while LearnDash still marks the
quiz complete and exhausts their single attempt (`repeats=0`).

## Acceptance criteria

- Resolve all courses owning `$quiz_id` server-side via `learndash_get_courses_for_step($quiz_id)`
  (both `primary` and `secondary`), falling back cleanly for standalone quizzes with no
  associated course.
- Authorize `save_quiz_results()` when the user satisfies LearnDash access for at least one
  course owning `$quiz_id`:
  - `sfwd_lms_has_access($course_id, $user_id)` is truthy, and
  - either `!learndash_lesson_progression_enabled($course_id)` (free-form progression) or
    `learndash_is_quiz_accessable($user_id, $quiz, false, $course_id)` is truthy.
- Keep standalone quiz authorization working when `$quiz_id` belongs to no course.
- Continue returning HTTP 403 (`Quiz access denied`) when the user lacks access to every
  course owning `$quiz_id`, or is blocked by linear progression in every course they can
  access.
- Add integration tests in `tests/integration/SaveQuizResultsGuardTest.php` covering:
  - secondary-course shared-step enrollment succeeds and persists rows,
  - user enrolled in an unrelated course is still denied with 403 and zero writes,
  - free-form progression allows access while linear progression blocks an inaccessible step.
- Add Playwright E2E coverage verifying a secondary-course student completes a shared-step
  מבדק and persists results.
- PHPUnit, PHPStan, PHPCS, JS tests, and staging integration/E2E checks pass.

## Notes

Targeted for `v0.4.1-rc2`. The authorization decision must remain server-authoritative:
even if `course_id` is ever passed from the client, the server must verify that the course
actually contains `$quiz_id` rather than trusting arbitrary client input.

## Work log

### 2026-12-14

- Reported from production (`v0.4.1-rc1`): a client completed a מבדק and their results were
  not saved.
- Investigated codebase and reproduced the exact HTTP 403 failure on staging for a
  secondary-course enrollment on shared-step quiz `1366`.
- Logged for `v0.4.1-rc2` release candidate.
- Added `ASTCC_Quiz_Handler::user_can_submit_quiz()` and `quiz_course_ids()` in
  `src/includes/class-astcc-quiz-handler.php` and wired `save_quiz_results()` in
  `src/course-customizer-php8.1.php:335-337` to authorize across all courses returned by
  `learndash_get_courses_for_step($quiz_id, true)` (with primary-course and standalone
  fallbacks), gating `learndash_is_quiz_accessable($user_id, $quiz, false, $course_id)` on
  `learndash_lesson_progression_enabled($course_id)`.
- Added unit tests in `tests/unit/QuizHandlerTest.php` and real WordPress/LearnDash
  integration tests in `tests/integration/SaveQuizResultsGuardTest.php` covering
  secondary shared-step courses, unrelated-course denial, and free-form progression.
- Verification: PHPUnit 151/151 (398 assertions), PHPStan clean, PHPCS clean, ddev PHP 8.3.37
  integration 69/69 (460 assertions). Dedicated Playwright E2E regression coverage is tracked
  in `ASTCC-TOOL-014`.
