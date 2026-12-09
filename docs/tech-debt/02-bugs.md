# Obvious bugs / fatals

## Fatals and hard errors

- `src/includes/class-astcc-database-manager.php:141,146,151,165,170` — `new WP_Error` inside `namespace CourseCustomizer` resolves to `CourseCustomizer\WP_Error` → fatal when reached.
- `src/includes/class-astcc-database-manager.php:169` — `catch (Exception $e)` resolves to `CourseCustomizer\Exception`; does not catch global `\Exception`.
- `src/includes/class-astcc-database-manager.php:233` — `$wpdb->last_error` with undefined `$wpdb` (should be `$this->wpdb`).
- `src/includes/class-astcc-expression-evaluator.php:252,332` — `round(strval($value, 0))`; `strval()` takes one argument → `ArgumentCountError`. Use `round((float) $value)`.
- `src/includes/class-astcc-database-manager.php:897` — calls undefined `generate_realistic_result()`. Broken dead path.
- `src/course-customizer-php8.1.php:456-465` — `exercise_from_question_id()` can return `null`; subsequent `$question_exercise["min"]` is a fatal.
- `src/includes/class-astcc-quiz-handler.php:145` — `$variable[0]` without empty check → undefined offset when a question has no expression variables.

## Logic / data correctness

- `src/includes/class-astcc-admin.php:215-224` — `update_exercise_min()` can return `WP_Error` (truthy) → handler reports success on failure.
- `src/includes/class-astcc-database-manager.php:85` — required `$exercise_id` after optional parameters → PHP 8.1+ deprecation; implicitly nullable params also deprecated.
- `src/includes/class-astcc-database-manager.php:491` — `add_exercise` passes 2 format specifiers for 6 columns.
- `src/includes/class-astcc-database-manager.php:193,215` — `$no_size_types` computed but unused; `TEXT(1)` etc. invalid SQL. Identifier interpolation unescaped.
- `src/includes/class-astcc-database-manager.php:52-58` — activation schema omits `min`, `max`, `exercise_type`, `exercise_description`; runtime ALTERs compensate.
- `src/course-customizer-php8.1.php:418-425` — `get_questions_is_time` mutates `$questions_ids` while iterating → mixed numeric/assoc JSON shape.
- `src/includes/class-astcc-quiz-handler.php:117-125` — cache overwritten per variable; multi-variable questions only cache last exercise.
- `src/includes/class-astcc-quiz-handler.php:50,64` — `$exercise["exercise_type"]` without null guard → warning/fatal when question maps to no exercise.
- `src/includes/class-astcc-quiz-handler.php:90` — `if (!$match && empty($matches[3]))` inverted/confusing; second regex may run unexpectedly.
- `src/course-customizer-php8.1.php:211` — `course_page_style` sets `$style_enqueued = false` instead of `true`; guard useless.
- `src/course-customizer-php8.1.php:214-237` — activation notice prints on every admin page forever (no transient gate).
- `src/includes/class-astcc-data-visualization.php:68` — reads `is_time` from a result row, but `database-manager.php:826` never selects `is_time` → always false; time charts broken.
- `src/includes/class-astcc-database-manager.php:793` — `get_filtered_results` select lacks `is_time`, but `src/admin/js/course-customizer-results.js:63` uses `result.is_time` → time values always raw seconds.
- `src/admin/js/course-customizer-results.js:64` — Type column calls `formatResult(result.exercise_type)` with undefined second arg; wrong helper.
- `src/admin/js/course-customizer-results.js:121`, `src/includes/js/user-results-table.js:122` — `escapeHtml` assumes string; numeric/null throws.
- `src/includes/class-astcc-data-visualization.php:249-352` — markup lacks `#filter-exercise`, `#search-input`, `#apply-filters`, `#message-container`; `user-results-table.js` binds/reads them. Filters never work; pagination incomplete.
- `src/admin/partials/course-customizer-results-display.php:40,44` — `intval` for result and `datetime-local` (`T` separator) into `DATETIME`; text/time results can’t be added, date may be rejected.
- `src/includes/class-astcc-admin.php:256` — same `intval` issue for manually added TEXT/TIME results.
- `src/includes/class-astcc-shortcodes.php:26` — registers `required_quiz`; README documents `[require_quiz]`.
- `src/includes/class-astcc-shortcodes.php:39-53` — `$atts[2]` href parsing is fragile/hacky.
- `src/admin/js/reports-page.js:1` — `new DualListbox` runs immediately; depends on CDN script already loaded. No DOM-ready guard.
- `src/admin/js/course-customizer-exercises.js:30,41` — `initialValue` captured once; after save comparison is stale. `cell.childNodes[0]` fragile.
- `src/admin/js/course-customizer-exercises.js:114-115` — `restoreCell` builds HTML via `innerHTML` from input value.
- `src/js/answer-checker-and-save.js:234-237,360-367` — single global `currentAnswer` across all questions; multi-question state can desync.
- `src/js/answer-checker-and-save.js:453-498` vs `src/includes/class-astcc-utilities.php:47-65` — client/server TIME+COUNT validation differs (seconds-only accepted PHP, rejected JS; COUNT hard-coded 1–9999 PHP ignores exercise min/max).
- `src/js/answer-checker-and-save.js:516-522` — returns `true` without storing when min/max/type null → answer omitted from submit.
- `src/js/answer-checker-and-save.js:626-630` — `allSpecialQuestions` comment says “at least one”; `.every()` on empty map returns true.
- `src/js/answer-checker-and-save.js:596-599` — `alert()` + `location.reload()` loses input on submit error.
- `src/includes/class-astcc-utilities.php:52-56` — COUNT validation ignores min/max.
- `src/includes/class-astcc-utilities.php:47-65` — odd quote handling via `stripslashes(trim($result_data,'"'))`.
- `src/includes/class-astcc-expression-evaluator.php:162-199` — `handle_function_call()` never called; documented `int()` / `test_output()` support broken. `has_function_call` merely aborts output.
- `src/includes/class-astcc-expression-evaluator.php:319-333` — time formatting wraps >24h and treats legit `00:00:00` as invalid.
- `src/includes/class-astcc-expression-evaluator.php:264-275` — re-queries exercise per variable after `fetch_variables_from_db` already did.
- `src/includes/class-astcc-quiz-handler.php:731` — `learndash_get_quiz_questions()` returns question post IDs; `exercise_from_question_id()` queries `learndash_pro_quiz_question.id` (pro-quiz IDs). ID-domain mismatch risk; `get_questions_from_quiz_id` uses legacy `quiz_id` column.
- `src/includes/class-astcc-database-manager.php:446-469` — writes literal `"invalid"` into `answer_data`; semantic hack.
- `src/includes/class-astcc-database-manager.php:689-703` — `remove_invalid_quiz_answers` deletes whole statistic row + ref; destructive.
- `src/includes/class-astcc-database-manager.php:553-568` — latest-result query lacks `LIMIT 1`.
- `src/includes/class-astcc-database-manager.php:373-393` — no transaction; partial inserts leave inconsistent results.
- No duplicate-submit guard (double click / refresh / repeated finish inserts duplicates).
