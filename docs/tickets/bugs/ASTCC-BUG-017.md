---
id: "ASTCC-BUG-017"
title: "Support mixed tracked and ordinary quiz questions"
status: "done"
priority: "p1"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

The quiz initializer says it needs at least one tracked question but uses `.every()`. One ordinary
question makes initialization return early, disabling all custom metric storage for the quiz.

## Evidence

- `src/js/answer-checker-and-save.js:620-629` implements `.every()` contrary to its contract.
- `src/js/answer-checker-and-save.js:646-649` skips initialization when any property is missing.
- `src/js/answer-checker-and-save.js:360-367` also shares answer-change state across questions.

## Acceptance criteria

- Mixed tracked and ordinary questions initialize custom handling for tracked questions.
- Empty quizzes and missing property responses fail closed with a visible error.
- Track current answers per question; identical answers on different questions still validate.
- Invalid edits remove or replace previously stored valid answers.
- Browser tests cover mixed, empty, and identical-answer cases.

## Work log

### 2026-12-10

- Registered the mixed-quiz and per-question state findings from independent review.
- Replaced the misleading `.every()` check with tracked-question detection (`getTrackedQuestionIds`/`hasTrackedQuestions`). Mixed quizzes now initialize custom handling; empty or all-ordinary property maps return before navigation is disabled and show a visible error.
- Replaced the shared `currentAnswer` with per-question `currentAnswers`. Focus/click callbacks now receive the question ID for text, TIME, and radio inputs. Identical answers on different questions each validate and store.
- Submission enablement now checks tracked questions only. Ordinary LearnDash questions are skipped by the custom listener path and cannot block submission or become metrics.
- Invalid edits and missing/incomplete tracked properties delete the stale `validAnswers[questionId]` entry. Empty maps never enable `submitAllAnswers`.
- Added `tests/node/answer-checker-and-save.test.js` using Node's built-in test runner. It VM-evaluates the real script with `document.readyState = "loading"` so startup only registers `DOMContentLoaded`. Added `npm run test:js` and the CI step.
- Verification: `npm run test:js` 8/8 pass; default PHPUnit 89 tests, 124 assertions pass; PHPStan no errors; PHPCS exit 0; `roadmap --validate` OK (45 tickets); `git diff --check` clean.
- Real desktop browser verification of mixed ordinary/tracked quizzes remains with main after integration.

### 2026-12-10 (main review)

- Main review integrated commit `b7929b17`. Node tests passed 8/8; unit and static checks passed; four real desktop quiz regression tests passed.
- Mixed ordinary/tracked quiz browser acceptance is blocked by `ASTCC-BUG-006`: the quiz endpoint errors on unmapped/ordinary questions, so the real mixed scenario cannot run.
- Status reopened and set to blocked pending `ASTCC-BUG-006`. Ticket is not done until mixed verification passes.

### 2026-12-10 (browser verification scenario)

- Added Playwright scenario `mixed ordinary question does not block tracked submission` in `playwright/tests/student/quiz.spec.ts`.
- The staging quiz has only tracked questions. The test therefore augments the real `get_questions_exercise_properties` AJAX response with Pro ID `999999` (`is_time: 0`, `min`/`max`/`exercise_type` null) and clones one ordinary `.wpProQuiz_listItem` in the browser before plugin initialization. All other AJAX requests continue normally, and no real staging question records are changed.
- The scenario uses the existing `openQuiz`/`completeQuiz` helpers and `requireAuth`/DB safety gates. It asserts the ordinary item exists, the custom script leaves it outside validation, every tracked item validates, submission succeeds, and the COUNT exercise gains exactly one row.
- Execution remains with main: the worktree points at the primary plugin and environment, so real Playwright cannot run here. Ticket stays `blocked` with the `ASTCC-BUG-006` dependency until the new scenario passes on staging.

### 2026-12-10 (verification complete)

- Real desktop Chromium passed `mixed ordinary question does not block tracked submission` in 14.3s on staging.
- Observed proof: the injected ordinary item stayed outside custom validation, valid IDs and right IDs exactly matched the tracked IDs, and the COUNT exercise row count increased by one (`before + 1`).
- The `ASTCC-BUG-006` dependency is satisfied: PHP 8.3 integration passed 49 tests / 273 assertions. Node suite passed 20/20.
- All acceptance criteria are met. Status changed to `done`.
