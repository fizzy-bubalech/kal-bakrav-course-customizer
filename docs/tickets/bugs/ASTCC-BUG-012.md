---
id: "ASTCC-BUG-012"
title: "Fix reports page DualListbox initialization order"
status: "done"
priority: "p2"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary
`reports-page.js` constructs `DualListbox` immediately and depends on a CDN script that may not be loaded yet.

## Evidence
- `src/admin/js/reports-page.js:1` runs `new DualListbox(...)` at parse time.
- `src/admin/partials/course-customizer-reports-display.php:33` loads the CDN script from the partial.

## Impact
ReferenceError or uninitialized widget depending on load order.

## Acceptance criteria
- Initialization runs after DOM ready and after the dependency.
- Dependency is enqueued with a pinned version and SRI, or vendored.
- Manual test on the reports page.

## Notes
Related to ASTCC-SEC-006.

## Work log

### 2026-12-10

- Vendored `dual-listbox` 2.0.0 from the npm tarball
  `https://registry.npmjs.org/dual-listbox/-/dual-listbox-2.0.0.tgz`
  (registry SHA-1 `941a40fc8ee11847b7dedee6ec8517980c1c8856`) into
  `src/admin/vendor/dual-listbox/`, including the MIT `LICENSE` and checksums in
  `src/admin/vendor/dual-listbox/README.md`.
- `src/includes/class-astcc-admin.php:84-113` now enqueues the local library as
  `dual-listbox`/`dual-listbox-css` at pinned version `2.0.0`; `reports-page`
  declares `dual-listbox` as a script dependency.
- `src/admin/js/reports-page.js:4-25` waits for DOM ready, returns safely if
  `.select1` or `window.DualListbox` is missing, and only then initializes.
- Removed the raw unversioned CDN script and stylesheet from
  `src/admin/partials/course-customizer-reports-display.php`.
- Tests added: `tests/node/reports-page.test.js` (DOM loading, missing
  library/select, normal init) and `tests/unit/AdminReportsAssetsTest.php`
  (enqueue handles, dependency order, pinned version, vendor files/checksums,
  rendered partial has no CDN markup).
- Verified: `node --test tests/node/*.test.js` (35 pass), PHPUnit (114 tests,
  215 assertions), PHPStan (no errors), PHPCS (clean), `roadmap --validate` OK,
  `git diff --check` clean.
- Real browser smoke on the Reports page remains for the main session; this
  worktree did not claim a manual browser pass.