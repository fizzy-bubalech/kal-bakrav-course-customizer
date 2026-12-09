---
id: "ASTCC-BUG-014"
title: "Fix time formatting edge cases and timezone handling"
status: "open"
priority: "p2"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Time formatting treats `00:00:00` as invalid, wraps beyond 24 hours, and hardcodes the Jerusalem timezone.

## Evidence
- `src/includes/class-astcc-expression-evaluator.php:319-333` returns `Invalid time` for `00:00:00`.
- `src/includes/class-astcc-utilities.php:85-99` converts time without validation.
- `src/includes/class-astcc-utilities.php:108,121` hardcodes `Asia/Jerusalem`.
- `src/includes/class-astcc-data-visualization.php:84-87` derives minutes/seconds with float math.

## Impact
Legitimate zero results shown as invalid; wrong timestamps for other sites; >24h wrap.

## Acceptance criteria
- `00:00:00` is valid.
- Durations over 24h do not silently wrap.
- Timezone uses WordPress settings.
- Tests cover zero, partial, invalid, and >24h values.

## Notes
Coordinate with ASTCC-ARCH-003.

## Work log

<!-- Add dated notes here. -->
