---
id: "ASTCC-TOOL-013"
title: "Add a safe local release and release-candidate graduation script"
status: "in-progress"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

Release publication is still a manual sequence of merge, version bump, tests, ZIP
verification, tag creation, and branch pushes. A local helper makes that sequence
repeatable for stable releases and release candidates while keeping publication an
explicit user opt-in. The helper is dry-run by default, never calls a publication API,
never moves an existing tag, and never starts Docker or ddev by itself.

## Evidence

- `justfile` previously exposed only the legacy merge-based `release` recipe.
- `.github/workflows/release.yml:37` runs the tag version guard before building the
  ZIP, but there was no local preflight that mirrored the same hard gate.
- `tests/release/check_version.py` accepted only stable `v<MAJOR.MINOR.PATCH>` tags
  before this ticket.
- `tests/release/verify-archive.sh` and `tests/release/activation-smoke.sh` already
  verify the artifact and restore the original staging plugin.
- `tests/integration/run.sh` and Playwright already enforce the destructive-test opt-in,
  staging environment, host allow-list, and fixture-user guards.
- `workflow-scripts/new_release.sh` is incomplete and is not the release path.

## Impact

The user can inspect a concrete plan, prepare or publish a stable release or release
candidate, and see every safety failure before a merge commit, tag, or push. The change
does not alter plugin behavior, production deployment, or the tag-triggered publication
workflow.

## Acceptance criteria

- [x] `workflow-scripts/graduate-release.sh` accepts a mandatory target
      `vX.Y.Z` or `vX.Y.Z-rcN`, where `N` is a nonnegative integer without leading
      zeros, and rejects malformed or arbitrary prerelease labels.
- [x] The default mode is a read-only dry run. It prints every stage and does not check
      out a branch, change a file, create a tag, or write to a remote.
- [x] `--prepare-only` performs local merge, exact version bump, commit, checks, package
      verification, and annotated tag without pushing.
- [x] `--push` is the explicit user publication opt-in. The agent did not run it. The
      script pushes `main` and the tag only after all local checks pass, then
      fast-forwards `dev` with `git merge --ff-only main` and pushes `dev`.
- [x] The script aborts clearly on a wrong branch, dirty worktree, stopped or
      rebuilding ddev, missing dependencies, root-guard mismatch, existing local or
      remote target tag, or failed checks. It never starts Docker/ddev and tells the
      user to run `just up`.
- [x] The script uses the existing `run.sh`, Playwright safety environment, `just sync`,
      root-anchored `/vendor/` rsync exclusion, `verify-archive.sh`, and
      `activation-smoke.sh`. It does not reset the database or duplicate the staging
      reset behavior.
- [x] The script generates the README changelog entry for the exact target, including
      `-rcN`, and does not rewrite prior changelog history.
- [x] `tests/release/check_version.py` accepts stable and `-rcN` tags, requires the
      header, constant, and topmost changelog to match the full expected version, and
      rejects `-rc`, `-RC`, other prerelease labels, build metadata, and mismatches.
- [x] `.github/workflows/release.yml` sets
      `prerelease: ${{ contains(github.ref_name, '-rc') }}` on the release action, so
      only RC tags create GitHub prereleases and stable tags create normal releases.
      A Python test asserts the expression exists and no always-true prerelease literal
      is present.
- [x] Python tests cover stable/RC parsing, RC metadata mismatch, malformed tags,
      dry-run no-change behavior, dirty/wrong-branch/local-tag/remote-tag aborts, and
      static lifecycle guarantees. PHP release tests keep `bash -n` and lifecycle
      coverage.
- [x] `README.md`, `tests/README.md`, and the just recipes document stable and release
      candidate semantics and the dry-run default.
- [x] The roadmap places `ASTCC-TOOL-013` in the candidate block after
      `ASTCC-TOOL-011` and before `ASTCC-TOOL-009`, with dependencies on
      `ASTCC-TOOL-002` and `ASTCC-TOOL-011`. `roadmap --validate` passes.
- [ ] The user runs the helper for the intended release or release candidate, observes
      the tag workflow, and verifies the published artifact. For an RC tag, the user
      confirms `gh release view <tag> --json isPrerelease,isDraft,assets` reports
      `isPrerelease: true`, no draft, and the expected assets; a stable tag must report
      `isPrerelease: false`. The ticket stays `in-progress` until that external
      execution is recorded.

## Notes

Ordering: candidate block, after `ASTCC-TOOL-011` and before `ASTCC-TOOL-009`.

Dependencies: `ASTCC-TOOL-002` (release checks and shared staging guards) and
`ASTCC-TOOL-011` (published release path and tag workflow evidence).

No GitHub push, tag creation, publication API call, `--publish`, or `--push` was
performed while preparing this ticket. User source edits and other uncommitted tickets
were left untouched.

## Work log

- 2026-12-10: Created the ticket for a general stable/RC graduation helper, keeping the
  target as a mandatory argument instead of hardcoding one version.
- 2026-12-10: Added `workflow-scripts/graduate-release.sh` with dry-run default,
  `--prepare-only`, explicit `--push`, read-only safety checks, local verification,
  artifact verification, activation smoke, and annotated tag creation after preflight.
- 2026-12-10: Generalized `tests/release/check_version.py` to accept stable `vX.Y.Z`
  and `vX.Y.Z-rcN`, added `--tag-only` for shared tag validation, and documented the
  candidate semantics in `README.md` and `tests/README.md`.
- 2026-12-10: Added `graduate` and `rc-graduate` just recipes, Python dry-run/safety
  tests, and PHP static lifecycle coverage. No branch, tag, or remote was changed.
- 2026-12-10: Local status: 51 Python tests pass, including dry-run no-change,
  local/remote tag aborts, malformed tags, and a fixture `--prepare-only` run that
  verifies the exact RC bump and local tag without a remote write. PHPUnit passes
  `148 tests, 391 assertions`; PHPStan reports no errors; PHPCS is clean; `bash -n`
  and `git diff --check` pass; the roadmap validates with 51 tickets and still selects
  `ASTCC-TOOL-013`.
- 2026-12-10: Added `prerelease: ${{ contains(github.ref_name, '-rc') }}` to the tag
  release action so only RC tags are GitHub prereleases. Added a Python guard test and
  documented post-publication inspection with
  `gh release view <tag> --json isPrerelease,isDraft,assets`. No push, tag, or
  publication API call was made. The actual user-run publication and tag workflow
  remain pending, so this ticket stays `in-progress`.
