---
id: "ASTCC-BUG-011"
title: "Fix admin inline edit state and activation notice"
status: "done"
priority: "p2"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary
Inline edit compares against stale initial values, rebuilds HTML with `innerHTML`, and the activation notice shows on every admin page forever.

## Evidence
- `src/admin/js/course-customizer-exercises.js:30,41` captures `initialValue` once.
- `src/admin/js/course-customizer-exercises.js:114-115` uses `innerHTML` with the value.
- `src/course-customizer-php8.1.php:214-237` always echoes the notice.
- `src/course-customizer-php8.1.php:211` sets `$style_enqueued = false` instead of `true`.

## Impact
Stale saves, DOM injection, and permanent admin notice noise.

## Acceptance criteria
- Current cell value is read at edit time.
- Cell updates use `textContent` plus a created icon node.
- Notice uses a transient/option and is dismissible.
- Static guard returns after first enqueue.

## Notes
Low risk, quick cleanup.

## Work log

- 2026-12-10 — Repaired inline edit and activation notice.
  - `src/admin/js/course-customizer-exercises.js` reads the cell value at edit time, compares the save against that current value, closes unchanged edits without a request, displays `data.data.new_value`, and rebuilds the cell with `textContent` plus a created icon node. No value is parsed as HTML.
  - `src/course-customizer-php8.1.php` queues a one-time `astcc_activation_notice` transient on activation, checks it in `admin_notices`, and deletes it before rendering. The notice markup and auto-dismiss stay. `course_page_style()` now sets `$style_enqueued = true`.
  - `tests/node/exercise-inline-edit.test.js` covers stale-value reads, unchanged saves, exact success display, and inert `restoreCell` output. `npm run test:js`: 34 passed.
  - `tests/static/SourcePolicyTest.php` activation policy is no longer `known-bug` and asserts the transient is set, read, and deleted. Added the course style guard assertion.
  - `playwright/tests/admin/admin.spec.ts` replaces the obsolete `test.fail` case and notice selector. It saves a different valid value, checks the exact cell text and database row, saves a second value, and restores the fixture in `finally`.
  - PHPUnit: 115 passed, 202 assertions. `--group known-bug`: 3 failures remain from ASTCC-SEC-007, ASTCC-BUG-013, ASTCC-SEC-008. PHPStan: no errors. PHPCS: clean. `roadmap --validate`: OK. Python ticket tests: 27 passed.
  - Staging Playwright run is left to the main session. The inline test was listed successfully but not executed here.
