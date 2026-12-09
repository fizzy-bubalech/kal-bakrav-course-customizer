# Performance

- `src/course-customizer-php8.1.php:132-134` — migration methods run on every request. `add_exercise_type_column()` → `change_result_datatype_in_result_table()` (`src/includes/class-astcc-database-manager.php:227-249`) runs `ALTER TABLE` unconditionally every request.
- `src/includes/class-astcc-database-manager.php:184-191` — `add_column` runs an `INFORMATION_SCHEMA` lookup 3× per request.
- Missing indexes: `results(user_id, exercise_id, result_date)`, `exercises(exercise_name)`. `get_exercise_by_name` is called per variable per expression.
- `src/includes/class-astcc-database-manager.php:532-545` — `get_all_results()` unbounded.
- `src/includes/class-astcc-database-manager.php:654-660` — `get_all_users()` unbounded.
- `src/includes/class-astcc-database-manager.php:748-805` — `get_filtered_results()` no pagination; loads whole result set for admin UI.
- `src/includes/class-astcc-database-manager.php:824-838` — `get_exercises_results()` N+1: one query per exercise.
- `src/includes/class-astcc-database-manager.php:929` — `LIKE %search%` on TEXT result; unindexable.
- `src/includes/class-astcc-expression-evaluator.php:43-50` — regex over full `learndash_content` + Elementor content on every render. No caching/transients for exercise lookups.
