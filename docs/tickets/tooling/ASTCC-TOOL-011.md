---
id: "ASTCC-TOOL-011"
title: "Publish v0.4.0 through GitHub"
status: "done"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

The release candidate was verified on staging, then published. `v0.4.0` is now public:
`main` and `dev` both point at `281db001`, the annotated tag is pushed, the tag workflow
passed, and the release asset was downloaded and verified. Production deployment was not
performed and was not requested; the owner installs the ZIP manually.

## Evidence

- `src/course-customizer-php8.1.php:6` and `:14` declare `0.4.0`; `README.md:111`
  starts the changelog at `0.4.0`.
- `.github/workflows/release.yml` runs the version guard and the test preflight, then
  builds and verifies the artifact. It publishes only for a pushed `v*` tag.
- `tests/release/check_version.py` accepts `v0.4.0` only after the source bump.
- `tests/README.md:324-352` documents the final RC checklist and names the tag workflow
  as the only release path.
- `gh auth status` reports no logged-in GitHub account in the primary checkout.

## Impact

The release is available to install through Plugins -> Add New -> Upload Plugin. The
staging-verified candidate became the production artifact when the tag workflow
published it.

## Blocker

Resolved on 2026-12-10. `gh auth status` now reports a logged-in account with `repo`
and `workflow` scopes, so branch and tag pushes and the publication API work. The token
was never requested, printed, or committed. No token appears in this ticket.

## Acceptance criteria

- [x] All staging closeout is complete: TOOL-002 `done` and the final RC checklist
      evidence recorded.
- [x] On `main`, the plugin header `Version`, `COURSE_CUSTOMIZER_VERSION`, and the
      topmost `README.md` changelog section are bumped to `0.4.0`.
- [x] `dev` is merged into `main` with `git merge --no-ff dev`.
- [x] `python3 tests/release/check_version.py v0.4.0` passes on the bumped `main`
      sources, and the tag test guard passes.
- [x] The correct branch and tag are pushed.
- [x] The tag-triggered workflow is observed, and its release artifact is downloaded
      and verified.
- [x] No deployment to production happens unless the user separately asks for it.
      Production deployment was not performed and was not requested.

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
- 2026-12-10: Authentication resolved. `gh auth status` reports account
  `fizzy-bubalech` active with `repo` and `workflow` scopes; the HTTPS remote change was
  repo-local only and git plus API authentication both work. No token was requested,
  printed, or committed.
- 2026-12-10: Publication complete. Pushed `main` at `281db001`, pushed the annotated
  `v0.4.0` tag, and fast-forward synced `dev` to the same commit and pushed it.
  `git ls-remote origin` reports `main`, `dev` at `281db001e3557e1e984a72fcbe3ab321e70a0461`
  and `refs/tags/v0.4.0^{}` at the same commit.
- 2026-12-10: GitHub run `48565384359` (`Create Release on Tag`, event `push`, head
  `v0.4.0`) concluded `success`. Jobs: `Test preflight / PHP syntax and dependencies`
  (149218609400), `Test preflight / Unit, static, Node, Python, roadmap` (149218731038),
  and `Build, verify, and publish` (149219326474) all succeeded. The staging integration
  and Playwright jobs were skipped by design. `Prepare and Zip Project`,
  `Verify release archive`, and `Create Release` steps all passed.
- 2026-12-10: Published release
  https://github.com/fizzy-bubalech/kal-bakrav-course-customizer/releases/tag/v0.4.0
  is public and not a draft or prerelease. Asset `course-customizer-php8.1.zip`, size
  3,373,512 bytes, sha256
  `9838455ce849b1ff09e839183582015122187f36ba0f9b552a0200c3ca02d2d8`, matching the
  GitHub API digest.
- 2026-12-10: Downloaded the published asset to
  `/tmp/opencode/astcc-github-v040/course-customizer-php8.1.zip`; `sha256sum` matches and
  `tests/release/verify-archive.sh` prints `[release] archive verified`.
- 2026-12-10: Dependency alert query for open Dependabot alerts returned none. Node 20
  deprecation warnings in the workflow log are informational tooling upkeep for the next
  release, not a current failure.
- 2026-12-10: Marked `done`. Production deployment was not performed and was not
  requested; the owner installs the ZIP manually through the WordPress admin. No tag was
  moved and no second release was created.
