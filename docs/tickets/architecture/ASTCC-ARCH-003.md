---
id: "ASTCC-ARCH-003"
title: "Refactor timezone handling, quiz-type detection, and legacy is_time"
status: "open"
priority: "p3"
type: "refactor"
area: "backend"
milestone: "refactor"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Timezone is hardcoded, quiz type is inferred from a title substring, and `is_time` duplicates `exercise_type`.

## Evidence
- `src/includes/class-astcc-utilities.php:108,121` hardcodes `Asia/Jerusalem`.
- `src/includes/class-astcc-utilities.php:19-38` detects metric quizzes by Hebrew/English title substring.
- `src/includes/class-astcc-database-manager.php:85-93,478-496` maintains both `is_time` and `exercise_type`.

## Impact
Wrong timestamps outside Israel; brittle quiz classification; two sources of truth.

## Acceptance criteria
- Use WordPress timezone APIs.
- Quiz type comes from explicit metadata or configuration.
- Deprecate `is_time` with a migration path.
- Tests cover timezone and classification.

## Notes
Low urgency, high clarity gain.

## Work log

<!-- Add dated notes here. -->
