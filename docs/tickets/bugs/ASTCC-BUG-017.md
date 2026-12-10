---
id: "ASTCC-BUG-017"
title: "Support mixed tracked and ordinary quiz questions"
status: "blocked"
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
