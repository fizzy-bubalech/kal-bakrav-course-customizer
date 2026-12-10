---
id: "ASTCC-SEC-010"
title: "Enforce quiz prerequisites server side"
status: "open"
priority: "p1"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

The required-quiz shortcode and next-lesson script rely on browser redirects, CSS, and click
handlers. They do not protect content or URLs when they are treated as authorization gates.

## Evidence

- `src/includes/class-astcc-shortcodes.php:89-109` returns protected page content plus a JS redirect.
- `src/includes/js/course-page-script.js:19-41` disables only the rendered next-lesson link.

## Acceptance criteria

- Confirm where LearnDash already enforces progression and document that boundary.
- Enforce custom prerequisites in early server-side LearnDash access hooks.
- Restricted responses contain no protected content and no authorization bypass through direct URLs.
- Browser styling remains user experience only, never the access check.
- Integration tests cover allowed and denied users with JavaScript disabled.

## Work log

### 2026-12-10

- Registered the independent access-control review finding.
