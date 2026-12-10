---
id: "ASTCC-BUG-016"
title: "Preserve intended attempts in report exports"
status: "done"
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

## Behavior contract

- The report exports exactly one cell per learner and exercise: that learner's **latest**
  attempt.
- "Latest" is ordered by `result_date DESC, result_id DESC`. A same-date tie goes to the
  higher `result_id`.
- Older attempts are skipped. They never overwrite the latest value.
- Every exported result stays an explicit string cell, including formula-looking text
  (`=1+1`). SEC-003 is unchanged.
- Reports do not add attempt columns or any other report feature.

## Work log

### 2026-12-10

- Independent review confirmed oldest-attempt corruption in the current report loop.
- Implementation started, but work was paused before commit because BUG-001 and BUG-002
  must take P0 priority. This is a scheduling pause, not a blocker. The partial diff is parked
  in git stash `ASTCC-BUG-016-paused-for-P0`; resume after those P0 tickets are done.
- Paused work restored from stash `ASTCC-BUG-016-paused-for-P0` without conflict. Partial
  diff was intact and no later edits had been made.
- Added the latest-attempt behavior contract, a testable report builder, and unit plus
  integration coverage. Integration builds a real XLSX, reads it back with PhpSpreadsheet,
  and asserts the newest same-date attempt plus explicit-string formula text.
- Work completed and pending commit.
- Verification: full unit suite, Node tests, PHPStan, PHPCS, roadmap validation, and Python
  tooling tests pass. A local PHP workbook round-trip through the same builder confirmed the
  latest same-date value and explicit-string formula text.
- Real PHP 8.3 staging integration could not run in this session because the Docker socket
  denied access. The integration test is implemented and ready for the main session to run
  against the bind-mounted staging checkout.
