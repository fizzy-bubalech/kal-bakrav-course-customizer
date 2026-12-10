---
id: "ASTCC-ARCH-004"
title: "Improve admin reports: hide staff accounts, format Excel output, add charts and column widths"
status: "open"
priority: "p2"
type: "refactor"
area: "backend"
milestone: "refactor"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

Admin reports include staff accounts, and the exported workbook is unstyled with no column sizing and no visual summary. Filter administrator accounts out of reports and make the Excel export readable.

## Evidence

- `src/includes/class-astcc-reports.php:84-88` builds report rows from every user ID found in results, with no role check.
- `src/includes/class-astcc-reports.php:128-145` fetches display names with `get_users(['include' => ...])` and never excludes administrators or users with `manage_options`.
- `src/includes/class-astcc-reports.php:89-104` writes a bare header row and rows; there is no header styling, freeze pane, filter, or column width call.
- `src/includes/class-astcc-reports.php:149-152` writes every cell as an explicit string; no number, date, alignment, or border formatting is applied.
- No chart is created anywhere in the report builder. PhpSpreadsheet chart support is already vendored at `src/vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/`.
- Source: site-owner report feedback, verified against current source.

## Impact

Staff accounts pollute student reporting and skew any totals. The export is hard to read, and the owner cannot see trends without manual work.

## Acceptance criteria

- Report rows exclude administrator accounts and any user with `manage_options`. A student who is also a group leader or teacher stays in the report.
- Exclusion happens once in the user lookup path so every report uses the same filter. Add a filter hook or documented method if a future report needs staff rows.
- Header row is bold, has a fill colour, and stays visible with a frozen pane.
- Column A and exercise columns have explicit widths. Long exercise headers wrap instead of pushing the sheet wide.
- Data range gets an autofilter and thin borders, and numeric results use a numeric cell format.
- At least one chart is generated from the report data, for example a bar chart of average result per exercise, with a clear title and axis labels.
- Chart and formatting work uses only the bundled PhpSpreadsheet library; no new dependency.
- Tests cover the staff-account filter and confirm the workbook contains expected styling and a chart.
- Rendered workbook checked in Excel or LibreOffice: headers readable, columns spaced, chart displays.

## Notes

This is a report presentation ticket. Keep the existing latest-attempt-per-user semantics unchanged.

Chart placement: put the chart below the data table or on a separate summary sheet so the existing row/column map stays stable.

## Work log

### 2026-12-10

- Created from site-owner report feedback. Evidence verified against current source.
