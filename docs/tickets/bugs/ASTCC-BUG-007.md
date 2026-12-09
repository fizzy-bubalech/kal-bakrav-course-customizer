---
id: "ASTCC-BUG-007"
title: "Fix frontend user results table controls and filters"
status: "open"
priority: "p1"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
The user results table markup is missing the filter, search, apply, and message elements that its JS binds to.

## Evidence
- `src/includes/class-astcc-data-visualization.php:249-352` renders the table without those controls.
- `src/includes/js/user-results-table.js:3,28,115` binds `#apply-filters`, `#filter-exercise`, `#message-container`.

## Impact
Filters never work, pagination is incomplete, and errors cannot display.

## Acceptance criteria
- Markup includes exercise filter, search input, apply button, and message container.
- Initial load and pagination work.
- Empty state and error state render.
- Manual browser test.

## Notes
Also check `get_user_filtered_results` response shape.

## Work log

<!-- Add dated notes here. -->
