---
id: "ASTCC-SEC-005"
title: "Fix auth gates and remove dead AJAX surface"
status: "open"
priority: "p1"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
AJAX handlers use inconsistent or missing capability checks, and a logged-out endpoint is registered for a login-only handler.

## Evidence
- `src/course-customizer-php8.1.php:246-247,377,405,439` uses `read_private_posts` as the gate.
- `src/includes/class-astcc-admin.php:317-346` has a nonce check but no capability check.
- `src/includes/class-astcc-data-visualization.php:29` registers `wp_ajax_nopriv_get_user_filtered_results` although the handler requires login.

## Impact
Inconsistent authorization. Future refactors can accidentally expose data or mutations.

## Acceptance criteria
- One documented capability policy for plugin AJAX actions.
- `handle_ajax_request` checks `current_user_can()`.
- `nopriv` handler removed or given a real logged-out contract.
- Tests cover allowed and denied users.

## Notes
Prefer capability checks plus nonce, not one or the other.

## Work log

<!-- Add dated notes here. -->
