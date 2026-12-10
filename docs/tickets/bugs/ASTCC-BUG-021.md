---
id: "ASTCC-BUG-021"
title: "Hide custom tracking error on ordinary quizzes"
status: "done"
priority: "p2"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

Ordinary LearnDash quizzes show the red alert "Custom answer tracking is unavailable for
this quiz." The message belongs only to tracked quizzes whose custom handling cannot
initialize. A quiz with no tracked questions is a normal quiz, not an error.

## Evidence

- `src/js/answer-checker-and-save.js:741-746` shows the alert whenever
  `hasTrackedQuestions()` is false.
- `src/course-customizer-php8.1.php:159-169` enqueues the script for every
  `sfwd-quiz` page, including quizzes with no exercise expressions.
- `src/course-customizer-php8.1.php:538-544` returns `exercise_type: null` for ordinary
  questions, so an ordinary quiz legitimately yields no tracked questions.
- `tests/node/answer-checker-and-save.test.js:238-282` asserts the alert for an
  all-ordinary response, which preserves the bug.

## Acceptance criteria

- An ordinary quiz shows no custom tracking alert and keeps native LearnDash navigation.
- Custom handling stays disabled when no tracked questions exist.
- A failed properties request still shows a visible error.
- Node tests cover the ordinary-quiz and request-failure cases.
- `npm run test:js` and the default PHP checks pass.

## Work log

### 2026-12-10

- Registered from staging feedback. The script is enqueued for every quiz, so any quiz
  without tracked questions renders the error block.
- Removed the visible alert for a response with no tracked questions. The initializer now
  logs and returns, leaving native LearnDash navigation enabled. A failed properties
  request still shows the red error through the existing catch path.
- Updated `tests/node/answer-checker-and-save.test.js`: the all-ordinary case expects no
  error element, and a new case rejects a failed request and asserts the visible error.
- Verification: `npm run test:js` 40/40 pass. Staging synced with `just sync`.
