---
id: "ASTCC-ARCH-001"
title: "Refactor autoloading, class structure, and dead code"
status: "open"
priority: "p2"
type: "refactor"
area: "backend"
milestone: "refactor"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Composer PSR-4 cannot load the plugin classes, the database manager owns too many responsibilities, AJAX registration is split, and dead code remains.

## Evidence
- `src/composer.json:16-20` maps `CourseCustomizer\` to `includes/`, but files are named `class-astcc-*.php`.
- `src/includes/class-astcc-shortcodes.php:10` has class typo `ASTCC_Shotcodes`.
- `src/includes/class-astcc-database-manager.php` owns schema, queries, migrations, quiz completion, and statistic mutation.
- `src/includes/class-astcc-admin.php:53-54` calls two different AJAX registration methods.
- Dead code: `check_database_info`, `generate_realistic_result` call, `get_questions_from_quiz_id`, `update_results_to_realistic_values`, `has_function_call`, `handle_function_call`, `format_int`, `test_output`, `add_procced_button_tooltip`.

## Impact
Manual requires, unclear ownership, duplicated registration, and risky dead paths.

## Acceptance criteria
- Autoloader loads all plugin classes without manual `require_once`.
- Schema/migrations, result queries, and quiz logic are separated.
- One AJAX registration path.
- Dead code removed or wired up.
- `declare(strict_types=1)` applied to new/edited files.

## Notes
Do after P0/P1 correctness fixes.

## Work log

<!-- Add dated notes here. -->
