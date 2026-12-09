---
id: "ASTCC-BUG-006"
title: "Fix quiz handler caching, null guards, and LearnDash ID mapping"
status: "open"
priority: "p1"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Quiz handler overwrites cache per variable, dereferences null exercises, and mixes LearnDash question post IDs with pro-quiz IDs.

## Evidence
- `src/includes/class-astcc-quiz-handler.php:117-125` overwrites `exercise_cache[$question_id]` in a loop.
- `src/includes/class-astcc-quiz-handler.php:50,64` dereferences `exercise_type` without null guard.
- `src/includes/class-astcc-quiz-handler.php:90` has inverted/confusing match logic.
- `src/includes/class-astcc-quiz-handler.php:145` uses `$variable[0]` without empty check.
- `src/includes/class-astcc-quiz-handler.php:731` and `src/includes/class-astcc-database-manager.php:711-721` mix question post IDs and `learndash_pro_quiz_question.id`.

## Impact
Wrong exercise mapping, warnings, and broken validation for multi-variable questions.

## Acceptance criteria
- Null-safe exercise lookups.
- All variables for a question are cached, not just the last.
- One documented ID domain for LearnDash question lookup.
- Tests with zero, one, and multiple variables.

## Notes
Verify against the installed LearnDash schema before changing the ID path.

## Work log

<!-- Add dated notes here. -->
