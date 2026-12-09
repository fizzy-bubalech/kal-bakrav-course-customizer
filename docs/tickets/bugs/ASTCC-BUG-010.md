---
id: "ASTCC-BUG-010"
title: "Fix shortcode names, attribute parsing, and JS-safe output"
status: "open"
priority: "p2"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Shortcode name disagrees with docs, href parsing uses a positional array hack, and a URL is embedded into JS without JSON encoding.

## Evidence
- `src/includes/class-astcc-shortcodes.php:26` registers `required_quiz`; README documents `require_quiz`.
- `src/includes/class-astcc-shortcodes.php:39-53` reads `$atts[2]` to parse href.
- `src/includes/class-astcc-shortcodes.php:100` embeds `esc_url()` in a JS string.

## Impact
Documented shortcode does not work; fragile attribute parsing; quote breakout risk.

## Acceptance criteria
- Register the documented name, or keep an alias and update docs.
- Attributes parsed through `shortcode_atts` only.
- Redirect URL passed via `wp_json_encode()`.
- Tests for default and malformed URLs.

## Notes
Update README in the same change.

## Work log

<!-- Add dated notes here. -->
