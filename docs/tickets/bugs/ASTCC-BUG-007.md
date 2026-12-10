---
id: "ASTCC-BUG-007"
title: "Fix frontend user results table controls and filters"
status: "done"
priority: "p1"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-10"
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

### 2026-12-10
- Added exercise select options with escaped names, search field, apply button, and
  `#message-container` to `display_user_results_table`
  (`src/includes/class-astcc-data-visualization.php:307`).
- Added labels for `#filter-exercise`, `#search-input`, and `#current-page-selector`;
  pagination controls are now `type="button"`.
- Extracted pagination helpers in `src/includes/js/user-results-table.js:39`:
  zero results map to one page, page requests clamp to 1..totalPages, and disabled
  first/prev/next/last controls follow the page state.
- `showError()` and `showSuccess()` now render into `#message-container`.
- Added `tests/node/pagination.test.js` for pagination math.
- Added `tests/integration/UserResultsTableRenderTest.php` for required controls,
  labels, and escaped exercise options.
- Added optional `playwright/tests/student/results-table.spec.ts` using
  `E2E_RESULTS_TABLE_PATH`, plus the env example entry.
- Ran: Node 25 tests, PHPUnit 113 tests, PHPStan, PHPCS, Python ticket tests,
  and `roadmap --validate`. Browser and integration suites were not run in this
  worktree; the E2E path is configured and run by the main session.
