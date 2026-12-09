---
id: "ASTCC-SEC-002"
title: "Add capability check and server-side validation to save_quiz_results"
status: "open"
priority: "p0"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
`save_quiz_results` trusts client data. Any logged-in user can submit arbitrary answers for any exercise.

## Evidence
- `src/course-customizer-php8.1.php:280-338` has nonce and login checks only.
- `src/course-customizer-php8.1.php:327-329` leaves `$result_value` uninitialized and accepts any type.
- `src/includes/class-astcc-utilities.php:47-65` is the validation logic that is not used server-side on save.

## Impact
Data integrity and privilege bypass. Users can write arbitrary results, including values outside exercise min/max.

## Acceptance criteria
- `current_user_can()` check with an appropriate capability.
- Server validates exercise type, min/max, and text length before insert.
- Unknown `exercise_type` is rejected; `$result_value` is initialized per row.
- Invalid or missing answers do not insert partial rows.
- Duplicate submission is rejected or de-duplicated.
- Tests cover valid, invalid, out-of-range, and unknown-type payloads.

## Notes
Client-side validation in `src/js/answer-checker-and-save.js` is not a security boundary.

## Work log

<!-- Add dated notes here. -->
