---
id: "ASTCC-BUG-011"
title: "Fix admin inline edit state and activation notice"
status: "open"
priority: "p2"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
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

<!-- Add dated notes here. -->
