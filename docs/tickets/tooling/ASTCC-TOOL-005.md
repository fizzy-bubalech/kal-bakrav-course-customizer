---
id: "ASTCC-TOOL-005"
title: "Pin plugin to PHP 8.3 to match production"
status: "done"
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
- `src/course-customizer-php8.1.php:3-10` now declares `Plugin Name: Course Customizer`,
  `Requires at least: 7.2`, `Requires PHP: 8.3`, and `License: AGPL-3.0-or-later`,
  matching `LICENSE`. The legacy main filename, activation path, and `0.3.7` version are
  unchanged.
- `README.md:65-66` now states WordPress 7.2+ and PHP 8.3+. No active metadata claim of
  PHP 8.1 or WordPress 5.0 remains; only the legacy filename and history mention 8.1.
- `tests/integration/EnvironmentTest.php:18-26` asserts the runtime major/minor is exactly
  `8.3`, without pinning the patch release.
- `tests/static/SourcePolicyTest.php:107-120` guards the plugin header platform and license.
- Implicit nullable constructor signatures were made explicit in `ASTCC_Admin`,
  `ASTCC_Data_Visualization`, `ASTCC_Expression_Evaluator`, `ASTCC_Quiz_Handler`,
  `ASTCC_Reports`, and `ASTCC_Shotcodes`. No behavior changed.
- SEC-011 left `src/composer.json` on `php: ^8.3`, platform `8.3`, and a regenerated
  lock/vendor tree. `composer validate` is valid and `composer show --platform` reports
  PHP 8.3 from the platform override. No dependency regeneration was needed here.
- Host checks pass on PHP 8.5.13 CLI: default PHPUnit 138 tests / 291 assertions, Node 39
  tests, PHPStan, PHPCS, and roadmap validation. `composer check-platform-reqs` exits 2
  only because the local CLI lacks `ext-gd` and `ext-iconv`; PHP 8.5 satisfies `^8.3`.
- PHP 8.3 integration/staging execution remains for the main run, which owns the ddev site.
  This isolated worktree has no staging site or those two PHP extensions.
