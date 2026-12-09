# Security

## Critical

- `src/course-customizer-php8.1.php:309-311` — `save_quiz_results` dumps full `$_POST` (answers, nonce) to `error_log`.
- `src/course-customizer-php8.1.php:280-338` — no `current_user_can()` check and no server-side min/max/type validation. Any logged-in user can POST arbitrary `quizData` and write arbitrary result values for any exercise.
- `src/course-customizer-php8.1.php:327-329` — `$result_value` not initialized per row; unknown `exercise_type` reuses previous loop value. No server-side range/type enforcement.
- `src/includes/class-astcc-reports.php:71` — user-controlled TEXT result written directly into XLSX cell. Formula injection via leading `=`, `+`, `-`, `@`.
- `src/includes/class-astcc-expression-evaluator.php:87-120` — debug HTML comments expose expressions and latest metric values to every page visitor.

## High

- `src/includes/class-astcc-quiz-handler.php:63,96,100,106,112,116,123` — answers/expressions logged. Also `src/includes/class-astcc-database-manager.php:221,233,449,466,590,733`, `src/includes/class-astcc-shortcodes.php:60`, `src/course-customizer-php8.1.php:203,449,453`.
- `src/includes/class-astcc-admin.php:317-346` — `handle_ajax_request` verifies nonce but has no capability check.
- `src/admin/partials/course-customizer-exercises-display.php:59-61` — unescaped `max`, `exercise_type`, `exercise_description` output. Stored XSS if data enters outside the sanitizer.
- `src/includes/class-astcc-data-visualization.php:130` and `src/admin/partials/course-customizer-reports-display.php:33` — third-party CDN scripts without SRI; Chart.js pinned to old 3.7.0.
- `src/course-customizer-php8.1.php:246-247,377,405,439` — `read_private_posts` used as auth gate. Wrong capability; use a plugin-specific/manage capability.

## Medium

- `src/includes/class-astcc-data-visualization.php:29` — `wp_ajax_nopriv_get_user_filtered_results` registered although handler immediately requires login. Dead attack surface.
- `src/includes/class-astcc-shortcodes.php:64` — `update_option('quiz_completion_redirect_'.$user_id, …)` on page render: autoloaded, no nonce, never cleaned for logged-out users. Move to user meta/transient with autoload false.
- `src/includes/class-astcc-reports.php:83-98` — manual `header()` + `ob_end_clean` + `exit`; bypasses WP download conventions and can conflict with output buffers/security headers.
- `src/includes/class-astcc-shortcodes.php:100` — `esc_url()` embedded inside a JS string is not JS-safe. Use `wp_json_encode`.
- `src/includes/class-astcc-admin.php:117,135,246,269` and `src/admin/partials/*.php` — nonce action is literally `'nonce'`. Use distinct per-action nonces.
- `src/includes/class-astcc-data-visualization.php:118-140` — `json_encode()` of chart labels injected into `<script>` without `JSON_HEX_TAG`; harden against `</script>` breakout.
- `src/includes/class-astcc-utilities.php:19-38` — quiz-type detection by hardcoded Hebrew/English title substring; brittle business rule with security-adjacent behavior.
- `src/includes/class-astcc-reports.php:30-32` — `sanitize_text_field` before `intval` for exercise IDs is fine, but selected IDs are not checked against allowed values beyond existence. Confirm intent.

## Notes

- `save_quiz_results` nonce (`my_ajax_nonce`) is reused across several actions and localized on quiz pages. Per-action nonces would improve isolation.
- No rate limiting on result submission or expression evaluation.
