---
id: "ASTCC-SEC-006"
title: "Harden output escaping, JS embedding, and CDN assets"
status: "done"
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

### 2026-12-10

- Escaped the remaining exercise-table values with `esc_html()`:
  `src/admin/partials/course-customizer-exercises-display.php:58-61` now escapes
  `min`, `max`, `exercise_type`, and `exercise_description`.
- Escaped the admin landing-page links and version output:
  `src/admin/partials/course-customizer-admin-display.php:11-20`.
- Chart datasets now use `wp_json_encode()` with
  `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`:
  `src/includes/class-astcc-data-visualization.php:122-132`.
- Vendored Chart.js `3.9.1` from the npm tarball
  `https://registry.npmjs.org/chart.js/-/chart.js-3.9.1.tgz`
  (registry SHA-1 `3abf2c775169c4c71217a107163ac708515924b8`) into
  `src/js/vendor/chart.js/`, with the MIT `LICENSE.md` and origin/SHA-256 details
  in `src/js/vendor/chart.js/README.md`. Compatibility stays on the existing
  Chart.js 3.x API. The chart loads the local pinned
  `js/vendor/chart.js/chart.min.js?ver=3.9.1` URL instead of the CDN at
  `src/includes/class-astcc-data-visualization.php:134-147`.
- `required_quiz` now emits its JS redirect URL through `wp_json_encode()` with the
  same flags, while the fallback HTML link keeps `esc_url()`; the
  `user_display_name` shortcode returns `esc_html()`:
  `src/includes/class-astcc-shortcodes.php:68-110`.
- The reports partial already had no CDN markup after ASTCC-BUG-012, so that part
  needed no further change. BUG-019 chart identity/year behavior is unchanged.
- Tests added: `tests/unit/AdminExercisesOutputTest.php` (no raw admin XSS),
  `tests/unit/DataVisualizationOutputTest.php` (encoded adversarial exercise name,
  no raw closing-script breakout, local pinned chart URL and vendor checksum),
  `tests/unit/ShortcodesTest.php` (JS-safe redirect URL and escaped display name),
  `tests/static/SourcePolicyTest.php` (no raw `json_encode()` or CDN asset URLs),
  and `tests/integration/ChartRenderTest.php` (real database exercise name output).
- Verified on host PHP 8.5.13: PHPUnit `123 tests, 245 assertions` pass; Node
  `39` tests pass; PHPStan no errors with `--memory-limit=1G`; PHPCS clean;
  `roadmap --validate` OK; `git diff --check` clean.
- Unmet staging check: the integration suite and browser smoke were not run here.
  The ddev project is stopped and this session cannot reach the Docker daemon
  (`permission denied`). Real browser smoke remains for the main session.
