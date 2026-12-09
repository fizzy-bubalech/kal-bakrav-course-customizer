---
id: "ASTCC-SEC-003"
title: "Harden report generation against spreadsheet formula injection"
status: "open"
priority: "p0"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-09"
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

<!-- Add dated notes here. -->
