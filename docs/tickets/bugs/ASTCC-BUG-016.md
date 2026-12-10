---
id: "ASTCC-BUG-016"
title: "Preserve intended attempts in report exports"
status: "open"
priority: "p1"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

Every attempt for one user and exercise overwrites the same spreadsheet cell. Since input is
ordered newest first, the oldest attempt survives and all other attempts disappear.

## Evidence

- `src/includes/class-astcc-database-manager.php:852-858` orders results newest first.
- `src/includes/class-astcc-reports.php:63-72` repeatedly writes the same user/exercise cell.

## Acceptance criteria

- Define whether the report contains the latest attempt or all attempts.
- Export that contract without overwriting attempts.
- Use `result_date DESC, result_id DESC` for latest-attempt reports.
- Parse a generated workbook and assert two distinct attempts produce the intended value(s).

## Work log

### 2026-12-10

- Independent review confirmed oldest-attempt corruption in the current report loop.
