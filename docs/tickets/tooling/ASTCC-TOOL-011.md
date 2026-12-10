---
id: "ASTCC-TOOL-011"
title: "Publish v0.4.0 through GitHub"
status: "in-progress"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

The release candidate is verified on staging, but `v0.4.0` is not published. The tag
guard, the release workflow, and the final RC checklist exist. The remaining work is the
release promotion, the version bump on `main`, the `v0.4.0` tag, the branch/tag push,
and observation of the workflow and its artifact.

## Evidence

- `src/course-customizer-php8.1.php:6` and `:14` still declare `0.3.7`.
- `README.md:109-111` still starts the changelog at `0.3.7`.
- `.github/workflows/release.yml` runs the version guard and the test preflight, then
  builds and verifies the artifact. It publishes only for a pushed `v*` tag.
- `tests/release/check_version.py` accepts `v0.4.0` only after the source bump.
- `tests/README.md:324-352` documents the final RC checklist and names the tag workflow
  as the only release path.
- `gh auth status` reports no logged-in GitHub account in the primary checkout.

## Impact

No release is available to install through Plugins -> Add New -> Upload Plugin. The
staging-verified candidate cannot become the production artifact until the tag is
published.

## Blocker

The release cannot proceed until the user authenticates GitHub CLI in the primary
checkout. `gh auth status` currently reports that no account is logged in. This is an
authentication blocker, not an assumption that CI is available.

Do not request, print, or commit a token. The user owns the authentication step. Do not
push branches or tags, and do not change remote state, until authentication succeeds.

## Acceptance criteria

- [x] All staging closeout is complete: TOOL-002 `done` and the final RC checklist
      evidence recorded.
- [x] On `main`, the plugin header `Version`, `COURSE_CUSTOMIZER_VERSION`, and the
      topmost `README.md` changelog section are bumped to `0.4.0`.
- [x] `dev` is merged into `main` with `git merge --no-ff dev`.
- [x] `python3 tests/release/check_version.py v0.4.0` passes on the bumped `main`
      sources, and the tag test guard passes.
- [ ] The correct branch and tag are pushed.
- [ ] The tag-triggered workflow is observed, and its release artifact is downloaded
      and verified.
- [ ] No deployment to production happens unless the user separately asks for it.

## Notes

Ordering: after `ASTCC-TOOL-010` and before `ASTCC-TOOL-009` in the candidate block.

Dependencies: `ASTCC-TOOL-002` (verified staging closeout) and `ASTCC-TOOL-010` (tag
version guard).

## Work log

- 2026-12-10: Created the publication ticket after staging closeout. Roadmap position is
  after `ASTCC-TOOL-010` and before `ASTCC-TOOL-009`, with dependencies on
  `ASTCC-TOOL-002` and `ASTCC-TOOL-010`.
- 2026-12-10: Marked `blocked`. `gh auth status` reports no logged-in GitHub account, so
  the `dev` to `main` promotion and the branch/tag push cannot run. The user must
  authenticate before release work resumes. No token was requested, printed, or
  committed, and no tag was created or pushed in this checkout.
- 2026-12-10: Reopened from `blocked` to `open`, then moved to `in-progress` for local
  preparation only. Merged `dev` at `b8efb318` into `main` with `git merge --no-ff dev`;
  merge commit is `bd41199f`, and `main` is 68 commits ahead of `origin/main`.
- 2026-12-10: Bumped the plugin header `Version` and `COURSE_CUSTOMIZER_VERSION` to
  `0.4.0`, updated the README template version, and added the topmost `### 0.4.0`
  changelog section above `0.3.7`. Prior changelog entries are unchanged.
- 2026-12-10: Local preflight passed on `main`: `tests/release/check_version.py v0.4.0`
  (tag version guard accepted), PHPUnit `147 tests, 368 assertions`, Node 39/39, Python
  36/36, PHPStan no errors, PHPCS clean, `php -l` clean on changed PHP files, and
  `scripts/tickets.py roadmap --validate` OK.
- 2026-12-10: Publication remains pending remote authentication and is not verified.
  No tag was created, no branch or tag was pushed, and no publication API was called.
  The ticket stays `in-progress` and must not be marked `done` until the tag workflow is
  observed and its release artifact is downloaded and verified.
