---
id: "ASTCC-TOOL-004"
title: "Replace destructive dev2main with merge-based release and document branch workflow"
status: "done"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary

The `dev2main` recipe rebuilt `main` by wiping the tree and copying `dev` over it
(`git rm -rf .`). That discards history, silently deletes main-only files, and produces
an empty commit message. `dev` had also drifted 28 commits behind `main` while carrying
one unreleased code change, so the branches had no defined relationship.

## Evidence

- `justfile` old `dev2main` recipe: `git rm -rf .`, `git checkout dev -- .`,
  `git rm -rf workflow-scripts/`.
- `git rev-list --left-right --count main...origin/dev` was `28	11`.
- Production ran `read` capability checks, while `main` (0.3.7) had reverted to
  `read_private_posts`, so promoting `main` would have broken production.

## Acceptance criteria

- `dev` contains all of `main`, including the ticket system and docs.
- The destructive recipe is gone and replaced by a merge-based release path.
- Branch, release, and versioning rules are documented in `AGENTS.md`.
- `dev` is the working branch; `main` is release-only.

## Work log

### 2026-12-09

- Merged `main` into `dev` (`020f2f8b`). Kept `read` capability checks from `dev`,
  kept the ticket system and restored justfile recipes from `main`, kept
  `workflow-scripts/` on `dev`.
- Replaced `dev2main` with `just release` (`git merge --no-ff dev`, push, sync back).
- Documented roles, access, production stack, branch workflow, and staging rules in
  `AGENTS.md`.
- Noted that `workflow-scripts/new_release.sh` is incomplete and unused.
