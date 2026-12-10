---
id: "ASTCC-TOOL-010"
title: "Guard release tag against plugin version"
status: "done"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

The tag release workflow publishes any `v*` tag without checking that the tag matches
the plugin source. A typo or an early tag can therefore publish a ZIP whose header,
runtime constant, and README changelog disagree with the release name. Add a stdlib-only
version guard before the release artifact is built, and make the final RC checklist use
the tag-triggered workflow as the only release path.

## Evidence

- `.github/workflows/release.yml:3-6` triggers on any `v*` tag.
- `.github/workflows/release.yml:39-49` builds and zips the release without comparing the
  tag to `src/course-customizer-php8.1.php` or `README.md`.
- `src/course-customizer-php8.1.php:4` declares `Plugin Name: Course Customizer`.
- `src/course-customizer-php8.1.php:6` declares the header `Version: 0.3.7`.
- `src/course-customizer-php8.1.php:14` defines `COURSE_CUSTOMIZER_VERSION` as `0.3.7`.
- `README.md:109-111` starts the changelog at `### 0.3.7`.
- `tests/README.md:313-328` described a manual ZIP build in the final RC checklist, so a
  release could bypass the tag workflow.

## Acceptance criteria

- [x] `tests/release/check_version.py <tag>` uses only the Python standard library, makes
  no network call, and requires lowercase exact SemVer `v<MAJOR.MINOR.PATCH>`.
- [x] The guard fails clearly when the tag does not match the plugin header `Version`,
  the `COURSE_CUSTOMIZER_VERSION` constant, or the topmost `README.md` changelog
  section.
- [x] The guard fails when the plugin header name is not `Course Customizer`.
- [x] The current `0.3.7` sources are a valid sentinel, and a `v0.4.0` fixture passes.
  Version, name, constant, and README-highest mismatches fail.
- [x] `.github/workflows/release.yml` runs the guard after checkout and before
  `Prepare and Zip Project`, so a mismatch publishes no artifact.
- [x] The final RC checklist says tag `v0.4.0` triggers the existing workflow, requires
  tag/source consistency, and keeps no duplicate non-tag manual release path.
- [x] `tests/python/test_release_version.py` covers valid current sources, the `0.4.0`
  fixture, wrong tag, wrong header version, wrong constant, wrong plugin name, bad tag
  forms, missing changelog, and a mismatched topmost README section.
- [x] The roadmap contains `ASTCC-TOOL-010` in the candidate block immediately after
  `ASTCC-TOOL-002` and before `ASTCC-TOOL-009`. Total tickets become 46 and `next`
  still selects `ASTCC-TOOL-002`.

## Work log

- 2026-12-10: Started the tag version guard and release-doc alignment work.
- 2026-12-10: Added `tests/release/check_version.py`. It validates lowercase exact
  SemVer, the plugin name, `Version`, `COURSE_CUSTOMIZER_VERSION`, and the topmost
  README changelog section, with a `--root` option for fixtures.
- 2026-12-10: Added the guard to the tag release workflow before artifact preparation.
  Added Python tests for the current `0.3.7` sentinel, a `0.4.0` fixture, and failure
  paths. `v0.4.0` is the target release and is not published by this ticket.
- 2026-12-10: Updated the final RC checklist to bump header/constant/README on `main`
  only after green verification, verify with `python3 tests/release/check_version.py
  v0.4.0`, then push tag `v0.4.0` as the single release path. Removed the separate
  manual ZIP-build release step.
- 2026-12-10: Verification passed: `v0.3.7` matches the current sentinel sources, and
  `v0.4.0` fails against them until the release bump; the `0.4.0` fixture passes. Ran
  36 Python tests (9 new), 39 Node tests, 147 PHPUnit tests (365 assertions), PHPStan,
  PHPCS, and roadmap validation (46 tickets). `next` still selects `ASTCC-TOOL-002`.
  `v0.4.0` is the target release, not published here. No tag was created or pushed and
  no remote publication API was called. The header and topmost changelog remain
  `0.3.7` until the final `main` bump after green verification.
