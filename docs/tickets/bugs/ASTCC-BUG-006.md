---
id: "ASTCC-BUG-006"
title: "Fix quiz handler caching, null guards, and LearnDash ID mapping"
status: "done"
priority: "p1"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-10"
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

### 2026-12-10

- Confirmed the public question domain: `learndash_get_quiz_questions()` returns `[post_id => pro_id]`; consumers now use the ProQuiz values. `get_questions_ids_from_quiz_id()` documents that map.
- Split the quiz-handler exercise caches into ProQuiz-ID and question-post-ID domains so equal numeric IDs cannot collide. Null question/post, empty text, unknown exercise, and null IDs return no match without warnings.
- Added `exercises_from_question_id()`: scans every `[eval formula="..."]` and `%% ... %%` expression in source order, de-duplicates variables, and caches all mapped exercises. `exercise_from_question_id()` remains the first match for Save validation; its docblock states that limitation.
- `is_time_question()` / `is_time_question_from_question_id()` now return false for a missing exercise.
- Rebuilt both quiz property AJAX responses as fresh maps keyed by ProQuiz ID. Ordinary/unmapped questions now yield `is_time: 0`, `min: null`, `max: null`, `exercise_type: null`; `get_questions_is_time` returns only `is_time` entries. Save validation and ASTCC-SEC-002 access checks are unchanged.
- Added `tests/unit/QuizHandlerTest.php` (zero, one, multiple variables, mixed forms, cache-domain collision, null IDs/post/question) and `tests/integration/QuizQuestionMapTest.php` (ProQuiz-keyed response shape and no fatal).
- Verification on host: default PHPUnit 113 tests / 196 assertions pass; `npm run test:js` 8/8; PHPStan no errors; PHPCS clean; `php -l` clean; fuzz 10,000 iterations no crashes. Host CLI is PHP 8.5.13.
- Unmet staging check: ddev is stopped and Docker is unavailable to this account, so the PHP 8.3 integration suite and browser verification remain for main.

<!-- Add dated notes here. -->
