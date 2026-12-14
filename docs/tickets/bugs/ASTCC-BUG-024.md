---
id: "ASTCC-BUG-024"
title: "Fail closed on quiz initialization until tracked properties load"
status: "done"
priority: "p1"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-14"
updated: "2026-12-14"
---
## Summary

On `autostart=1` quizzes, the plugin waits for the asynchronous
`get_questions_exercise_properties` AJAX response before disabling quiz submission buttons.
If initialization is slow or fails (network blip, expired cached nonce, or server error),
the native LearnDash finish button remains enabled and clickable, allowing students to
submit a tracked מבדק natively with zero custom results saved.

## Evidence

- `src/js/answer-checker-and-save.js:727-766` awaits `loadQuestionExerciseProperties()` at
  lines `733-735` before calling `disableAllQuizNavigationButtons()` at line `748`.
- On failure (`src/js/answer-checker-and-save.js:762-765`), `init()` displays the English
  banner `"Custom answer tracking failed to initialize."` and returns without disabling
  `input[name="checkSingle"]` or attaching `handleButtonClick`.
- All 17 tracked מבדקים on staging use `autostart=1` (`modus=3`), so inputs and the finish
  button render immediately and stay clickable before `init()` resolves or whenever it
  fails.

## Impact

If the initial properties request fails or lags on a slow mobile connection, a student can
fill out and submit a tracked מבדק through native LearnDash, exhaust their single attempt
(`repeats=0`), and save no exercise results.

## Acceptance criteria

- Disable quiz submission/navigation buttons immediately once the quiz DOM is ready, before
  awaiting `loadQuestionExerciseProperties()`.
- Re-enable native buttons with no alert when `loadQuestionExerciseProperties()` succeeds
  and `hasTrackedQuestions()` is false (ordinary LearnDash quiz, preserving
  `ASTCC-BUG-021`).
- Keep submission disabled when `loadQuestionExerciseProperties()` fails and show a clear
  visible error instructing the student to refresh and try again rather than submitting
  untracked.
- Ensure any answer entered before listeners finish attaching is either prevented until
  ready or reconciled into validation state so `validAnswers` cannot silently miss a value.
- Update and add Node tests in `tests/node/answer-checker-and-save.test.js` covering:
  - buttons are disabled while `loadQuestionExerciseProperties()` is pending,
  - ordinary quizzes re-enable buttons without an error banner,
  - failed property requests keep submission locked and show the error banner.
- `npm run test:js` and Playwright student quiz tests pass.

## Notes

Targeted for `v0.4.1-rc2`. Preserves the `ASTCC-BUG-021` contract that ordinary LearnDash
quizzes keep native behavior with no error banner.

## Work log

### 2026-12-14

- Identified during root-cause audit of missing production מבדק results (`v0.4.1-rc1`).
- Logged for `v0.4.1-rc2` release candidate.
- Updated `src/js/answer-checker-and-save.js` so `init()` disables quiz navigation and
  submit buttons immediately after `validateDependencies()`, before awaiting
  `loadQuestionExerciseProperties()`.
- Added `enableAllQuizNavigationButtons()` to restore native controls cleanly for ordinary
  quizzes with no tracked questions (no error banner, preserving `ASTCC-BUG-021`), while
  failed property requests keep buttons disabled and show a Hebrew + English reload prompt.
- Added `reconcileExistingAnswer()` in `attachQuestionListeners()` and pre-init value
  alignment in `setupTimeInputs()` so values typed before initialization completes are
  validated and never silently dropped.
- Updated and expanded `tests/node/answer-checker-and-save.test.js` (`npm run test:js`
  43/43 pass). Dedicated Playwright E2E regression coverage is tracked in `ASTCC-TOOL-014`.
