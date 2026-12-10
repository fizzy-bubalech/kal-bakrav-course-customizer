---
id: "ASTCC-BUG-020"
title: "Fix admin asset versioning and malformed templates"
status: "open"
priority: "p3"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

Admin script versioning checks a URL instead of a local path, and two templates contain malformed
markup left over from the historical vault bug list.

## Evidence

- `src/includes/class-astcc-admin.php:285-290` passes a URL to `file_exists()`/`filemtime()`.
- `src/admin/partials/course-customizer-admin-display.php:7` has an unclosed paragraph and placeholder text.
- `src/admin/partials/course-customizer-reports-display.php:10-31` never closes the report form.
- Source: Obsidian `30-Notes/tasks/fix bugs in plugin.md`, verified against current source.

## Acceptance criteria

- Derive script versions from a local file path with a fallback.
- Close template elements and remove placeholder copy.
- Check rendered markup and confirm the asset URL contains the file modification version.

## Work log

### 2026-12-10

- Registered verified leftovers from the historical Obsidian review.
