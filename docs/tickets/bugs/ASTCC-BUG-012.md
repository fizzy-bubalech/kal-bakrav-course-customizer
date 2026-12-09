---
id: "ASTCC-BUG-012"
title: "Fix reports page DualListbox initialization order"
status: "open"
priority: "p2"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
`reports-page.js` constructs `DualListbox` immediately and depends on a CDN script that may not be loaded yet.

## Evidence
- `src/admin/js/reports-page.js:1` runs `new DualListbox(...)` at parse time.
- `src/admin/partials/course-customizer-reports-display.php:33` loads the CDN script from the partial.

## Impact
ReferenceError or uninitialized widget depending on load order.

## Acceptance criteria
- Initialization runs after DOM ready and after the dependency.
- Dependency is enqueued with a pinned version and SRI, or vendored.
- Manual test on the reports page.

## Notes
Related to ASTCC-SEC-006.

## Work log

<!-- Add dated notes here. -->
