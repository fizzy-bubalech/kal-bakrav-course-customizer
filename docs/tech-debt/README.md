# Course Customizer — Tech Debt Index

Snapshot of the codebase as found. No code changed.

| File | Topic | Items |
|---|---|---|
| [01-security.md](01-security.md) | Security holes, auth, leaks, injection | 14 |
| [02-bugs.md](02-bugs.md) | Fatals, obvious bugs, broken features | 41 |
| [03-performance.md](03-performance.md) | Per-request queries, missing indexes, unbounded loads | 9 |
| [04-architecture.md](04-architecture.md) | Refactors, dead code, structure, i18n | 18 |
| [05-tooling-upgrades.md](05-tooling-upgrades.md) | Dependencies, repo hygiene, CI, docs | 12 |

All references are relative to `src/` unless the path already starts with `src/` or `docs/`.

## Working tickets

The analysis is now split into 29 local Markdown tickets under `docs/tickets/`.

```bash
python3 scripts/tickets.py list --priority p0
python3 scripts/tickets.py show ASTCC-SEC-001
python3 scripts/tickets.py start ASTCC-SEC-001
python3 scripts/tickets.py index
```

See `docs/tickets/README.md` for the format and workflow. No network, tokens, or external tracker.

## Suggested fix order

1. **Security stop-the-bleeding** — remove debug logging/HTML comments; add capability checks and server-side validation in `save_quiz_results`.
2. **Fatals** — namespaced `WP_Error` / `Exception`; `strval()` misuse; undefined `generate_realistic_result`.
3. **Data correctness** — missing `is_time` selects; client/server validation parity; uninitialized `$result_value`; `get_questions_is_time` mutation.
4. **Migrations off the request path** — add db-version option, stop running `ALTER TABLE` every request, add indexes.
5. **Repo hygiene** — untrack `vendor/` and `composer.phar`, add `.gitignore`, tests, PHPCS, CI.
6. **Refactor** — de-duplicate JS/PHP, rename classes/files to match autoload, remove dead code, add i18n.

## Highest-risk single issues

- `src/course-customizer-php8.1.php:309-311` — POST payload (answers + nonce) logged.
- `src/course-customizer-php8.1.php:280-338` — no capability check / no server-side validation for saved results.
- `src/includes/class-astcc-database-manager.php:141,146,151,165,170` — `WP_Error` resolves to `CourseCustomizer\WP_Error` → fatal.
- `src/includes/class-astcc-expression-evaluator.php:252,332` — `strval($value, 0)` → `ArgumentCountError`.
- `src/course-customizer-php8.1.php:132-134` — DB migration + `ALTER TABLE` on every request.
