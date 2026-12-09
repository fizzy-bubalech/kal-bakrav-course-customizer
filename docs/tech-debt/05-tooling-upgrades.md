# Tooling / upgrades / docs

## Repo hygiene

- `src/vendor/` committed: 935 tracked files. `src/composer.phar` (3 MB) committed. No `.gitignore` anywhere. Remove from git, ignore, install via CI.
- `.distignore` lists `phpcs.xml.dist`, `phpunit.xml.dist`, `tests`, `bin`, `workflow-scripts` — none exist. No tests, no PHPCS, no PHPUnit, no static analysis.

## CI / dependencies

- `.github/workflows/release.yml` — no lint/test step; release built straight from tag. Add `composer validate`, PHPCS, tests, version check.
- `src/composer.json` — missing `ext-*` requirements (PhpSpreadsheet needs `ext-gd`, `ext-zip`, `ext-dom`, `ext-mbstring`, etc.); no `require-dev`.
- Locked: `symfony/expression-language v6.4.32`, `phpoffice/phpspreadsheet 5.7.0`. Confirm current upstream majors and PHP support before next bump.
- WordPress minimum: README says 5.0+, but `%i` prepare placeholder (`src/includes/class-astcc-database-manager.php:271`) needs WP 6.2+. Code uses PHP 8.1 enums. Correct minimums.
- Pinned CDN: Chart.js 3.7.0 (`src/includes/class-astcc-data-visualization.php:130`), DualListbox (`src/admin/partials/course-customizer-reports-display.php:33`). Vendor locally with SRI or enqueue properly.

## Docs / release

- README feature list drifts: `require_quiz` vs `required_quiz`; no docs for `exercise_type`, `exercise_description`, reports, TEXT answers.
- No upgrade path/db-version tracking. Add `db_version` option + versioned migrations instead of runtime ALTERs.
- `justfile:3,8,14` — hardcoded absolute path `/home/ast/Projects/kalbakrav.co.il`; repo lives elsewhere. Non-portable.
- `justfile:18-25` — `dev2main` runs `git rm -rf .` then checkout; destructive and easy to misuse.
- `docs/` — old `.odg`/PDF schema diagrams; no text schema doc or migration notes.
- No `.editorconfig`, no JS/CSS lint config, no PR CI workflow.
