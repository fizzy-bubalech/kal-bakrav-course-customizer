---
id: "ASTCC-BUG-019"
title: "Fix chart instance and year handling"
status: "open"
priority: "p2"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

Chart canvases reuse fixed IDs and chart coordinates use only week number. Multiple shortcode
instances conflict, and observations across a year boundary can share or misorder coordinates.

## Evidence

- `src/includes/class-astcc-data-visualization.php:123-125` emits fixed canvas IDs.
- `src/includes/class-astcc-data-visualization.php:64-82` uses week plus weekday without a year.

## Acceptance criteria

- Every chart shortcode instance has unique, valid selectors and independent Chart.js state.
- X coordinates are chronological across year boundaries.
- TIME values use a continuous, correctly labelled time scale.
- Browser coverage includes two chart shortcodes and December/January results.

## Work log

### 2026-12-10

- Registered additional chart correctness findings from independent review.
