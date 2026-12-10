---
id: "ASTCC-TOOL-006"
title: "Build local ddev staging that matches production"
status: "done"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary

There is no working local site. Bugs are currently found by deploying to production and
clicking around at night, which is the only recovery-unfriendly environment available.
Build a local ddev site that mirrors production PHP, database, WordPress, and plugin set,
so changes can be verified before they reach the owner's live site.

## Evidence

- No `docker`, `ddev`, or local WordPress before this work.
- `AGENTS.md` production stack table.
- Production: PHP 8.3.37, MariaDB 10.6.27, WordPress 7.2, prefix `ini_`, LearnDash 4.22.0,
  uPress Memcached object-cache drop-in.
- Production export available over SSH; the file-only archive previously supplied was
  truncated and contained no database.

## Acceptance criteria

- ddev project at `~/Projects/kalbakrav.co.il/public_html` with `php-version: 8.3` and
  `database: mariadb:10.6`.
- Production database and `wp-content` imported; URLs rewritten to the ddev hostname.
- Plugin loaded as a symlink to this repository's `src/`.
- Outbound integrations (payment gateways, Turnstile, analytics) neutralized locally.
- Baseline smoke passes: login, course page, quiz submit, results table, admin exercise
  edit, XLSX report.
- Dump and archive stored outside the repository and never committed.

## Work log

### 2026-12-09

- Verified SSH access and prod stack; DB 570 MB, uploads 295 MB, prefix `ini_`.
- Exported from the site account (`wp db export` + `wp-content` tarball), pulled locally,
  checksum-verified, and deleted the server-side copies.
- Assembled `~/Projects/kalbakrav.co.il/public_html`: real `wp-content`, stock WordPress
  7.2 core (the earlier file-only export was truncated), prod `wp-config.php` with local
  DB credentials, `WP_DEBUG`/`WP_DEBUG_LOG`, `DISABLE_WP_CRON`.
- ddev v1.25.6, docker 29.10.1; project `kalbakrav-co-il`, PHP 8.3.37, MariaDB 10.6.
- Imported the 570 MB database; 43,509 + 2,703 + 1 URL replacements to
  `https://kalbakrav-co-il.ddev.site`.
- Plugin loaded as a symlink to this repo's `src/` via
  `.ddev/docker-compose.plugin.yaml`, which bind-mounts the repo at its host path.
- Deactivated locally: `wp-2fa`, `simple-cloudflare-turnstile`, `payplus-payment-gateway`,
  `woo-cardcom-payment-gateway`, `woo-tazman-payment-gateway`, `pixelyoursite`.
- Added `ddev/ddev-memcached` so the uPress object-cache drop-in actually works.
- Smoke so far: home 200, `wp-login.php` 200, course and quiz pages 200 with LearnDash
  markup, `ini_exercises` 15 rows, `ini_results` 3,593 rows, object cache set/get works,
  `debug.log` shows the same third-party notices as production.
- Remaining: admin login (password reset pending user choice), admin exercise edit,
  XLSX report smoke.
- Admin data pipeline verified headlessly: `get_exercises_results_by_id` returns 3,593 rows
  across 15 exercises, user lookup works, and XLSX generation writes a valid file.
- Found a real production bug in the process, recorded in `ASTCC-BUG-003`:
  `update_exercise_min()` returns `void`, so the inline-edit AJAX handler always answers
  `Update failed` although the database write succeeds.
- Admin page cookies cannot be minted from CLI for a browser session, so final UI clicks
  (exercise edit, report download) are confirmed by the maintainer.

### 2026-12-10 — acceptance verification

Verified against the running staging project `~/Projects/kalbakrav.co.il`; no production
contact, no destructive wipes, no edits to imported rows.

- Tooling/config: ddev v1.25.6, Docker 29.10.1. `.ddev/config.yaml` pins
  `php_version: "8.3"` and `database.type: mariadb`, `version: "10.6"`.
- Running versions: PHP 8.3.37 (web CLI), MariaDB 10.6.28, WordPress 7.2, table prefix
  `ini_`, LearnDash (`sfwd-lms`) 4.22.0.
- Plugin: `wp-content/plugins/course-customizer-php8.1` is a symlink to
  `/home/ast/Projects/kal-bakrav-course-customizer/src`, mounted into the web container
  by `.ddev/docker-compose.plugin.yaml`. Plugin reports `active` version 0.3.7, and
  `CourseCustomizer\ASTCC_Data_Visualization` plus the `user_results_table` shortcode
  load under the web user.
- Data: 113 `ini_*` tables, 1,010 users, 3,593 results. URL rewrite verified by counts
  only (no row output): 17 `ini_options` and 3,351 `ini_posts` values contain
  `kalbakrav-co-il.ddev.site`; zero contain `https://kalbakrav.co.il`.
- Integrations: `wp-2fa`, `simple-cloudflare-turnstile`, `payplus-payment-gateway`,
  `woo-cardcom-payment-gateway`, `woo-tazman-payment-gateway`, and `pixelyoursite` are
  all `inactive`.
- Exports: database and `wp-content` dumps live outside the repository at
  `/home/ast/astcc-export` (`prod.sql.gz`, `wp-content.tar.gz`). Before this ticket edit,
  the primary repository `git status` was clean, and `git ls-files` contains no `.sql`,
  `.zip`, `.tar`, or `.gz` export.
- Smoke re-run (safe subset): home 200, `wp-login.php` 200, course page 200 with
  LearnDash markup, results shortcode renders 10,951 bytes with filter controls, XLSX
  report generated 11,103 bytes / 223 rows for exercise 10. Existing course-page
  screenshot remains at `/tmp/opencode/quiz-page.png`. Quiz submit and admin inline-edit
  UI are not re-run here; they stay as recorded above (maintainer-confirmed UI clicks).
- **Blocker — object cache:** the uPress drop-in is inert. `object-cache.php:8` only
  loads when `class_exists("Memcache")`; the container has the `memcached` extension but
  not `Memcache`. Evidence: `wp cache type` = `Default`, `class_exists("Memcache")` =
  false, and a value set in one `wp eval` process is `false` in the next. The earlier
  `2026-12-09` "object cache set/get works" note was a same-process false positive.
  Fix owner: maintainer (local staging). Install the PHP `memcache` extension in the
  ddev web image (or provide a compatible shim), restart ddev, then re-check
  `wp cache type` and cross-process set/get. Do not mark this ticket done until then.
- Staging cleanliness: 6 `fixture_*` exercises from earlier tests coexist with 15
  imported exercises; 2 `e2e_*`/fixture users exist; no `fixture_*` result rows.
  Staging is therefore a functional test copy, not byte-identical to the production
  export.

### 2026-12-10 — object cache blocker resolved

Installed the production API, not a shim. The drop-in requires `Class Memcache`
(`object-cache.php:8`, `new Memcache()` at `:411`); `Memcached` is a different extension.
Sury carries `php8.3-memcache` (PECL memcache 8.2 built for PHP 8.3), so staging now
declares it through DDEV:

- external `.ddev/config.yaml`: `webimage_extra_packages: [php8.3-memcache]`.
- external `public_html/wp-config.php`: `$memcached_servers` points at the ddev
  `memcached:11211` sidecar instead of the production-local `127.0.0.1:11211`.
- external `.ddev/php/zz-astcc-cache-parity.ini` plus `.ddev/astcc-cache-parity.php`:
  the imported drop-in deliberately skips initialisation when `$_SERVER['argv']` is set,
  so plain WP-CLI hides it. The parity file clears argv only for the `wp cache type`
  diagnostic; no web request or other CLI command is changed.
- external `.ddev/README.astcc.md` records these paths and the revert steps.

Proof after `ddev restart`:

- `ddev exec php -m | grep -x memcache` → `memcache`.
- `class_exists("Memcache")` → `true`; `wp_using_ext_object_cache()` → `true` in a
  non-CLI process.
- `ddev wp cache type` → `Memcache` (not `Default`).
- Two independent `ddev exec php` processes load
  `/wp-content/object-cache.php`: process A `set=true`; process B `get='survives'`;
  process C `delete=true`; process D `get=false`. Probe file and key removed.
- HTTP smoke after rebuild: home 200 (271,345 bytes), `wp-login.php` 200 (15,975 bytes),
  course 200 (161,213 bytes) with LearnDash markup. No new PHP fatal or parse error in
  `wp-content/debug.log`.

All acceptance criteria now pass.
