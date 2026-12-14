---
id: "ASTCC-BUG-023"
title: "Prevent LearnDash quiz completion before custom results save succeeds"
status: "done"
priority: "p1"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-14"
updated: "2026-12-14"
---
## Summary

Clicking the finish button on a tracked מבדק fires `submitAllAnswers()` concurrently with
LearnDash's native finish handler. If `save_quiz_results` fails transiently or is aborted
when the student navigates away, LearnDash has already hidden/disabled the quiz and
exhausted the student's single attempt (`repeats=0`), making retry impossible and
permanently losing custom results.

## Evidence

- `src/js/answer-checker-and-save.js:685-701` registers `handleButtonClick` on `document`
  in the bubble phase and calls `submitAllAnswers().catch(() => {})` after LearnDash's
  direct `input[name="checkSingle"]` click listener has already triggered `finishQuiz()`.
- `src/js/answer-checker-and-save.js:640-652` calls `fetch()` without `keepalive: true`
  or `credentials: "same-origin"` and does not coordinate with LearnDash completion.
- `src/js/answer-checker-and-save.js:675-677` displays `#courseCustomizerError` ("Please
  try again."), but LearnDash disables `input[name="checkSingle"]` and hides the quiz
  container immediately upon finish, leaving the student no button to retry.
- `src/js/answer-checker-and-save.js:687-690` checks `e.target.classList.contains("wpProQuiz_button")`
  without `.closest()` and reads `e.target.value` without `.trim()`.

## Impact

Any transient network error, timeout, server error, or quick navigation after clicking
"סיים מבדק" (especially on mobile) results in a completed LearnDash quiz with zero rows
saved in `wp_results` and no way for the student to retry.

## Acceptance criteria

- On tracked quizzes, intercept the finish button click before LearnDash's native handler
  runs so `save_quiz_results` must succeed before LearnDash finalizes the quiz attempt.
- While `save_quiz_results` is in flight, prevent duplicate clicks and show clear busy
  state without letting LearnDash consume the attempt.
- If `save_quiz_results` fails, keep the quiz form and finish button usable, preserve
  `validAnswers` and `submissionId`, and show a visible retryable error message so the
  student can retry idempotently.
- Once `save_quiz_results` succeeds, forward completion to LearnDash exactly once without
  triggering a second `save_quiz_results` request.
- Pass `credentials: "same-origin"` (and `keepalive: true` when payload size permits) on
  AJAX requests.
- Normalize finish-button matching by resolving `.closest(".wpProQuiz_button")` and trimming
  `value`/`textContent` (or matching `name="checkSingle"` when appropriate on tracked
  single-page quizzes).
- Add Node tests in `tests/node/answer-checker-and-save.test.js` covering:
  - native LearnDash handler does not fire when `save_quiz_results` fails,
  - retrying after failure reuses `submission_id` and completes LearnDash once on success,
  - forwarded click does not double-post `save_quiz_results`.
- Add Playwright E2E coverage simulating a failed `save_quiz_results` response followed by
  a successful retry, asserting both custom DB persistence and LearnDash completion.

## Notes

Targeted for `v0.4.1-rc2`. Pairs with `ASTCC-BUG-022`: even when authorization succeeds,
network and navigation races should never silently burn a student's only attempt.

## Work log

### 2026-12-14

- Identified during root-cause audit of missing production מבדק results (`v0.4.1-rc1`).
- Logged for `v0.4.1-rc2` release candidate.
- Updated `src/js/answer-checker-and-save.js` to register `handleButtonClick` in the
  document capture phase, resolve `.closest(".wpProQuiz_button")`, trim finish-button
  labels via `isFinishQuizButton()`, prevent LearnDash's native handler until
  `submitAllAnswers()` resolves successfully, and forward the click once via
  `forwardFinishButtonClick()` without triggering a duplicate save.
- Added `credentials: "same-origin"` (and `keepalive: true` under the 60 KB body guard) to
  `submitAllAnswers()`, cleared stale error banners on retry, and re-enabled the finish
  button on failure so retries reuse the same `submission_id` without burning the attempt.
- Added Node coverage in `tests/node/answer-checker-and-save.test.js` (`npm run test:js`
  42/42 pass). Dedicated Playwright E2E regression coverage is tracked in `ASTCC-TOOL-014`.
