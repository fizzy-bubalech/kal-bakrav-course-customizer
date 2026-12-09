---
id: "ASTCC-ARCH-002"
title: "Refactor duplicated JS, inline assets, i18n, and plugin metadata"
status: "open"
priority: "p2"
type: "refactor"
area: "frontend"
milestone: "refactor"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Formatting/escaping/filter logic is duplicated across JS files, assets are inline in PHP, and the plugin is not translation-ready.

## Evidence
- `src/includes/class-astcc-data-visualization.php:126-211,249-352` contains inline JS/CSS.
- `formatResult`/`escapeHtml` duplicated in `src/admin/js/course-customizer-results.js`, `src/includes/js/user-results-table.js`, and `src/admin/js/course-customizer-exercises.js`.
- `src/includes/class-astcc-admin.php:182-183` uses text domain `your-text-domain`.
- `src/course-customizer-php8.1.php:3-8` lacks `Requires at least`, `Requires PHP`, `License`, `Text Domain`, `Domain Path`.

## Impact
Inconsistent behavior, cache-busting issues, and no translation support.

## Acceptance criteria
- Shared JS helpers loaded as one asset.
- CSS/JS enqueued from files with versions.
- All strings use the plugin text domain and `load_plugin_textdomain()`.
- Plugin header is complete.

## Notes
Coordinate with ASTCC-SEC-006.

## Work log

<!-- Add dated notes here. -->
