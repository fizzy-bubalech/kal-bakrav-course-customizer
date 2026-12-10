---
id: "ASTCC-SEC-006"
title: "Harden output escaping, JS embedding, and CDN assets"
status: "open"
priority: "p1"
type: "security"
area: "frontend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary
Several outputs are unescaped, JS data is embedded without hex escaping, and third-party assets load from CDNs without integrity.

## Evidence
- `src/admin/partials/course-customizer-exercises-display.php:59-61` outputs `max`, `exercise_type`, and `exercise_description` without escaping.
- `src/includes/class-astcc-data-visualization.php:118-140` injects `json_encode()` output into an inline script.
- `src/includes/class-astcc-shortcodes.php:100` places `esc_url()` inside a JS string.
- `src/includes/class-astcc-data-visualization.php:130` and `src/admin/partials/course-customizer-reports-display.php:33` load CDN scripts without SRI.

## Impact
Stored XSS risk if data enters outside the sanitizer; script breakout risk; supply-chain risk from CDNs.

## Acceptance criteria
- All admin output uses `esc_html()`, `esc_attr()`, or `wp_kses_post()` as appropriate.
- JS data uses `wp_json_encode()` with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`.
- URLs in JS use `wp_json_encode()`.
- Third-party assets are enqueued with pinned versions and SRI, or vendored locally.

## Notes
Low effort, broad prevention.

## Work log

<!-- Add dated notes here. -->
