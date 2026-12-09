---
id: "ASTCC-TOOL-001"
title: "Untrack vendor/composer.phar and add .gitignore"
status: "open"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Composer dependencies and the Composer binary are committed to git, and the repo has no `.gitignore`.

## Evidence
- `src/vendor/` has 935 tracked files.
- `src/composer.phar` (about 3 MB) is tracked.
- `git ls-files src/vendor | wc -l` returns 935.
- No `.gitignore` in repo root or `src/`.

## Impact
Huge diffs, stale dependencies, and a repo that is not reproducible from `composer.lock`.

## Acceptance criteria
- `src/vendor/` and `src/composer.phar` removed from git and ignored.
- `composer install` documented for local development.
- Release workflow still installs dependencies with `--no-dev --optimize-autoloader`.
- CI verifies it can install from lock.

## Notes
Do before CI changes.

## Work log

<!-- Add dated notes here. -->
