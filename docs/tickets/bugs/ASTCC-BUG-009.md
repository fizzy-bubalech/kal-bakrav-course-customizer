---
id: "ASTCC-BUG-009"
title: "Fix answer validation parity, uninitialized results, and duplicate submissions"
status: "open"
priority: "p1"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Client and server validate differently, result values can carry over between rows, and repeated submits create duplicates.

## Evidence
- `src/course-customizer-php8.1.php:327-329` does not initialize `$result_value` per row.
- `src/js/answer-checker-and-save.js:453-498` and `src/includes/class-astcc-utilities.php:47-65` use different TIME/COUNT rules.
- `src/js/answer-checker-and-save.js:516-522` returns true without storing when type/min/max is null.
- `src/js/answer-checker-and-save.js:626-630` treats an empty property map as all-special.
- `src/includes/class-astcc-database-manager.php:373-393` inserts without a transaction or duplicate guard.

## Impact
Inconsistent acceptance, missing answers, stale values inserted, and duplicate result rows.

## Acceptance criteria
- One shared validation contract, enforced server-side.
- `$result_value` initialized per row.
- Empty/missing question properties do not enable submission.
- Duplicate submission is rejected.
- Tests for COUNT, TIME, TEXT boundaries.

## Notes
Server is authoritative; JS is UX only.

## Work log

<!-- Add dated notes here. -->
