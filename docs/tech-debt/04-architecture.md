# Architecture / refactor

- `src/composer.json:16-20` — PSR-4 `CourseCustomizer\` → `includes/`, but filenames `class-astcc-*.php` don’t match class names; autoloader can’t load them. Manual `require_once` in main file. Use classmap or rename.
- `src/includes/class-astcc-shortcodes.php:10` — class typo `ASTCC_Shotcodes`; referenced consistently but confusing.
- `src/includes/class-astcc-database-manager.php` — owns schema, queries, migrations, quiz completion, and quiz-statistic mutation. Split repositories/migrations.
- `is_time` legacy column is redundant with `exercise_type`; both maintained in parallel (`src/includes/class-astcc-database-manager.php:85-93,478-496`). Consolidate.
- `src/includes/class-astcc-admin.php:53-54` — `init_ajax_handlers()` and `register_ajax_handlers()` both called from main; two registration paths. Merge.
- `src/includes/class-astcc-admin.php` — POST mutations happen during page render (`display_exercises_page`, `display_results_page`) instead of `admin_post_*`; harder to test/secure.
- Nonce action named literally `'nonce'` (`src/includes/class-astcc-admin.php:117,135,246,269`, partials). Use distinct actions.
- No `declare(strict_types=1)`; inconsistent types (`mixed`, `?array`, untyped params); mixed snake_case/camelCase.
- Dead code: `check_database_info`, `generate_realistic_result` call, `get_questions_from_quiz_id`, `update_results_to_realistic_values`, `has_function_call`/`handle_function_call`, `format_int`, `test_output`, `add_procced_button_tooltip`, `formatResult` in exercises.js.
- Empty error handlers: `src/includes/class-astcc-database-manager.php:80,494,231`.
- `is_metric` column semantics unused/ambiguous; quiz flow always writes `1`.
- Hardcoded timezone `Asia/Jerusalem` (`src/includes/class-astcc-utilities.php:108,121`) — use WP timezone APIs.
- Frontend and admin JS duplicate `formatResult`, `escapeHtml`, filter/pagination logic; extract a shared module.
- Inline CSS/JS in PHP (`src/includes/class-astcc-data-visualization.php:249-352,126-211`) — move to enqueued assets.
- No i18n: hardcoded Hebrew/English, `your-text-domain` (`src/includes/class-astcc-admin.php:182-183`), no `load_plugin_textdomain`.
- Plugin header (`src/course-customizer-php8.1.php:3-8`) missing `Requires at least`, `Requires PHP`, `License`, `Text Domain`, `Domain Path`.
- `src/includes/class-astcc-utilities.php:19-38` — quiz type detected by title substring; should be explicit metadata.
- `src/includes/class-astcc-data-visualization.php:41-214` — chart rendering and data shaping in one method; split data prep from markup.
