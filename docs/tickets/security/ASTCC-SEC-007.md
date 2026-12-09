---
id: "ASTCC-SEC-007"
title: "Fix redirect option storage, autoload, and nonce actions"
status: "open"
priority: "p2"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Per-user redirect URLs are stored as autoloaded options without cleanup, and admin nonces reuse a generic action name.

## Evidence
- `src/includes/class-astcc-shortcodes.php:64` calls `update_option('quiz_completion_redirect_' . $user_id, $url)` on render.
- `src/course-customizer-php8.1.php:349-352` reads and deletes the option.
- `src/includes/class-astcc-admin.php:117,135,246,269` and partials use nonce action `nonce`.
- `src/uninstall.php:9-13` does not remove these options.

## Impact
Option table bloat and autoload overhead; weak nonce semantics; uninstall leaves state behind.

## Acceptance criteria
- Redirect state uses user meta or a non-autoloaded option/transient.
- Uninstall removes all plugin options and user meta.
- Each admin action uses a distinct nonce action.

## Notes
Part of security and performance.

## Work log

<!-- Add dated notes here. -->
