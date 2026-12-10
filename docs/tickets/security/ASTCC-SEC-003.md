---
id: "ASTCC-SEC-003"
title: "Harden report generation against spreadsheet formula injection"
status: "done"
priority: "p0"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary
User-controlled TEXT results are written directly into XLSX cells. Values starting with `=`, `+`, `-`, or `@` can execute as formulas when opened.

## Evidence
- `src/includes/class-astcc-reports.php:71` writes `$result['result']` without formula escaping.
- `src/includes/class-astcc-reports.php:83-98` manually clears buffers, sends headers, and exits.

## Impact
CSV/XLSX formula injection. A malicious learner can craft a TEXT answer that runs in an administrator spreadsheet.

## Acceptance criteria
- Cells beginning with `=`, `+`, `-`, `@`, tab, or CR are prefixed or forced to string.
- Filename and headers are sanitized.
- Download path follows WordPress conventions where practical.
- Test covers a TEXT result starting with `=cmd`.

## Notes
Treat all learner-supplied result values as untrusted output.

## Work log

### 2026-12-10

- Expanded the review to learner display names and exercise labels, not only result values.
- Every untrusted report cell now uses `setCellValueExplicit(..., TYPE_STRING)`, preventing
  leading `=`, `+`, `-`, `@`, tab, and CR from creating formulas.
- Added real PhpSpreadsheet tests for all six control prefixes and ordinary text/numeric strings.
  The test also records PhpSpreadsheet's CR-to-LF normalization.
- Replaced single-buffer cleanup with complete buffer cleanup, WordPress `nocache_headers()`,
  and `X-Content-Type-Options: nosniff`. Filenames remain server-generated with no user input.
- Removed the incomplete source-policy placeholder; the real cell test is now a default gate.
- Added the production Composer autoloader to PHPStan so the new worksheet APIs are type checked.
- Cell tests report 16 assertions across eight payload classes; full default PHPUnit and PHPStan
  pass on host PHP 8.5.13. Workbook content assertions are expanded with BUG-016/E2E work.
