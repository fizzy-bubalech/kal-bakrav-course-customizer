---
id: "ASTCC-BUG-017"
title: "Support mixed tracked and ordinary quiz questions"
status: "open"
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
