---
id: "ASTCC-TOOL-003"
title: "Clean up docs, justfile, and pinned CDN dependencies"
status: "open"
priority: "p2"
type: "chore"
area: "docs"
milestone: "tooling"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
The justfile is machine-specific and destructive, docs are stale, and front-end libraries are pinned to old CDN URLs.

## Evidence
- `justfile:3,8,14` hardcodes `/home/ast/Projects/kalbakrav.co.il`.
- `justfile:18-25` has a destructive `dev2main` recipe.
- README feature list disagrees with shortcode implementation.
- `src/includes/class-astcc-data-visualization.php:130` pins Chart.js 3.7.0 from CDN.
- `src/admin/partials/course-customizer-reports-display.php:33` loads DualListbox from CDN.

## Impact
Non-portable developer workflow; docs mislead; old dependencies and supply-chain exposure.

## Acceptance criteria
- justfile uses repo-relative paths and no destructive default recipe.
- README matches actual shortcodes and features.
- Front-end libraries are vendored or enqueued with pinned versions and SRI.
- Schema/migration notes added under `docs/`.

## Notes
Coordinate with ASTCC-SEC-006 and ASTCC-BUG-010.

## Work log

<!-- Add dated notes here. -->
