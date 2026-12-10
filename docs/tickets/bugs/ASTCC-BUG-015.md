---
id: "ASTCC-BUG-015"
title: "Handle deleted users in report exports"
status: "done"
priority: "p1"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

Report generation assumes every result has a current WordPress user. Orphaned rows can produce
an invalid cell coordinate and a server error instead of an export.

## Evidence

- `src/includes/class-astcc-reports.php:47-51` excludes missing users from the row map.
- `src/includes/class-astcc-reports.php:69-72` reads the missing map entry without a fallback.
- The Playwright test already refers to this ticket ID.

## Acceptance criteria

- Orphaned results render as `user deleted` and never abort the report.
- Enable the deleted-user report test with a safely isolated fixture.
- Valid users and result values remain unchanged.

## Work log

### 2026-12-10

- Registered the previously undocumented finding from the Playwright test.
- Added one user-name mapping path that fills missing WordPress users with `user deleted`
  before worksheet row coordinates are assigned.
- Unit coverage proves a mixed existing/deleted user map. A ddev integration fixture inserts
  an isolated orphan result with foreign-key checks restored in `finally`, writes a text-safe
  workbook cell, and cleans up its result and exercise.
- Real PHP 8.3.37 integration passed: 16 tests, 68 assertions.
- Replaced the unsafe unseeded Playwright `fixme` plan with this isolated integration fixture.
