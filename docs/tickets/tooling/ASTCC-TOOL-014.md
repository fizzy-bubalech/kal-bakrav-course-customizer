---
id: "ASTCC-TOOL-014"
title: "Add Playwright E2E regression tests for shared-course and resilient quiz submission"
status: "done"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-14"
updated: "2026-12-14"
---
## Summary

Existing Playwright quiz tests run only against a single primary-course quiz (`quiz=14339`)
under happy-path network conditions. They did not catch the shared-step secondary-course
HTTP 403 regression (`ASTCC-BUG-022`), the save-vs-LearnDash completion race
(`ASTCC-BUG-023`), or the fail-open initialization race (`ASTCC-BUG-024`).

## Evidence

- `playwright/tests/student/quiz.spec.ts:51-180` tests only `E2E_QUIZ_PATH` (primary course
  `14265` / `quiz=14339`) with no shared-step secondary-course scenario.
- `playwright/helpers/quiz.ts:124-134` assumes `save_quiz_results`, `ld_adv_quiz_pro_ajax`,
  and `wp_pro_quiz_completed_quiz` all fire concurrently on the first click and never tests
  failure/retry or fail-closed initialization.
- Staging contains 11 shared-step tracked מבדקים (`shared_steps=yes`), including
  `quiz=1366` where secondary course `1504` is the primary student course while primary
  course `2988` has zero enrolled students.

## Impact

Future changes to quiz authorization, LearnDash hooks, or front-end submission handling
could silently reintroduce lost student results without failing CI or pre-release checks.

## Acceptance criteria

- Add Playwright E2E test covering a fixture student enrolled only in a secondary
  shared-step course completing a tracked מבדק and persisting results to `wp_results`
  (cleaning up temporary enrollment, attempts, and results afterwards).
- Add Playwright E2E test simulating a failed `save_quiz_results` response (HTTP 500) on
  first submit, asserting:
  - LearnDash native check/completion requests do not fire while save fails,
  - the error banner is shown and the finish button stays retryable,
  - retrying succeeds with the same `submission_id`, persists results once, and completes
    the LearnDash quiz.
- Add Playwright E2E test simulating a failed `get_questions_exercise_properties` response,
  asserting the finish button remains disabled and a visible error banner is shown.
- Add Playwright E2E test simulating an all-ordinary quiz property response, asserting the
  finish button is re-enabled and no error banner is shown.
- All Playwright tests enforce existing staging/fixture-user safety guards and leave the
  staging database clean.
- Full test suite passes: `npm run test:js`, PHPUnit, PHPStan, PHPCS, ddev integration, and
  Playwright student quiz specs.

## Notes

Targeted for `v0.4.1-rc2`. Depends on `ASTCC-BUG-022`, `ASTCC-BUG-023`, and
`ASTCC-BUG-024`.

## Work log

### 2026-12-14

- Created regression-test ticket alongside `ASTCC-BUG-022`, `ASTCC-BUG-023`, and
  `ASTCC-BUG-024` for `v0.4.1-rc2`.
- Added safety-guarded helpers `setCourseAccess()` and `quizStepPath()` in
  `playwright/helpers/db.ts` and exported `fillQuizAnswers()` / `waitForAjaxAction()` plus
  `openQuiz(page, overridePath?)` in `playwright/helpers/quiz.ts`.
- Added four Playwright E2E regression tests in `playwright/tests/student/quiz.spec.ts`:
  - `secondary shared-step course student submits quiz and persists results` (`quiz=1366`
    via secondary course `1504`, verifying COUNT/TIME/TEXT DB writes and cleaning up
    enrollment in `finally`),
  - `failed save_quiz_results blocks LearnDash finish and succeeds on retry` (HTTP 500 on
    first attempt leaves LearnDash unsubmitted and finish retryable; retry reuses
    `submission_id`, persists once, and completes LearnDash),
  - `failed property request keeps finish button disabled with visible error`,
  - `ordinary quiz re-enables native finish button with no error banner`.
- Verification:
  - Playwright student quiz suite (`student-desktop` + `student-mobile`): 20/20 passed.
  - `just test`: PHPUnit 151/151 (398 assertions), Node 43/43, Python 51/51, PHPStan
    clean, PHPCS clean, fuzz 50k/200k clean, roadmap valid.
  - `just test-integration` (ddev PHP 8.3.37): 69/69 (460 assertions).
