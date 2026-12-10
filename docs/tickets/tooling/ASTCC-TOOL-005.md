---
id: "ASTCC-TOOL-005"
title: "Pin plugin to PHP 8.3 to match production"
status: "in-progress"
priority: "p1"
type: "chore"
area: "backend"
milestone: "tooling"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary

The plugin metadata and Composer platform claim PHP 8.1, but production runs PHP 8.3.37
and the code already triggers 8.2+ behavior (dynamic property deprecations). The mismatch
means dependency resolution, linting, and testing all target the wrong language version.

## Evidence

- `src/course-customizer-php8.1.php:3-8` plugin header has no `Requires PHP`.
- `src/composer.json:9-14` sets `platform.php` to `8.1`.
- Production: PHP 8.3.37.
- `wp-content/debug.log` on production shows
  `Creation of dynamic property ... is deprecated`, which does not occur on 8.1.

## Acceptance criteria

- Plugin header declares `Requires PHP: 8.3`.
- `src/composer.json` platform is `8.3`.
- Vendored dependencies are installed against the 8.3 platform and committed as usual.
- Staging and CI run 8.3.

## Work log

### 2026-12-09

- Confirmed production PHP 8.3.37 over SSH.
- Header and Composer platform updated to 8.3.
- Vendor tree not yet regenerated against the 8.3 platform; do that once staging is up
  and can verify the plugin still loads.

### 2026-12-10

- Vendor tree regenerated against the PHP 8.3 platform as part of ASTCC-SEC-011.
  Dependency versions and audit evidence are recorded on that ticket.
