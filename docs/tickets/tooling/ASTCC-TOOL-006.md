---
id: "ASTCC-TOOL-006"
title: "Build local ddev staging that matches production"
status: "in-progress"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-09"
updated: "2026-12-09"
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
- Exporting from the site account to `~/astcc-export/`, then pulling locally.
