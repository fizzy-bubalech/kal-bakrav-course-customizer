---
id: "ASTCC-TOOL-012"
title: "Upgrade GitHub Actions Node runtime"
status: "open"
priority: "p2"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

The `v0.4.0` release workflow succeeded, but its logs report GitHub Actions runtime
deprecation warnings. `actions/checkout@v4` and `actions/setup-node@v4` target Node 20
and are being forced to run on Node 24. This is CI runtime upkeep for the next release.
It is not a plugin vulnerability, not a failed job, and not a blocker for publishing
`v0.4.0`.

## Evidence

- `.github/workflows/tests.yml:30` and `:50` use `actions/checkout@v4`.
- `.github/workflows/tests.yml:51` uses `actions/setup-node@v4` with
  `node-version: '22'`.
- `.github/workflows/tests.yml:95` and `:134` use `actions/checkout@v4` in the
  self-hosted integration and Playwright jobs.
- `.github/workflows/tests.yml:135` uses `actions/setup-node@v4` in the self-hosted
  Playwright job.
- `.github/workflows/release.yml:27` uses `actions/checkout@v4` in the tag release job.
- GitHub Actions run `48565384359`, job `Test preflight / PHP syntax and dependencies`,
  logged: `Node.js 20 is deprecated. The following actions target Node.js 20 but are
  being forced to run on Node.js 24: actions/checkout@v4.`
- GitHub Actions run `48565384359`, job `Test preflight / Unit, static, Node, Python,
  roadmap`, logged the same warning for `actions/checkout@v4, actions/setup-node@v4`.
- The same run's `Build, verify, and publish` job succeeded, including
  `Prepare and Zip Project`, `Verify release archive`, and `Create Release` for
  `v0.4.0`.

## Impact

The warnings add noise to otherwise green runs. A future GitHub removal of the Node 20
compatibility path can break the workflows if the actions stay on deprecated majors.
The plugin source, release artifact, and `v0.4.0` tag are unaffected.

## Acceptance criteria

- [ ] At the start of next-release work, evaluate the then-supported action majors and
      runner runtime for `actions/checkout` and `actions/setup-node`. Record the chosen
      versions and the supporting release notes in the work log. Do not guess an exact
      new version in this ticket; the implementer documents the verified choice.
- [ ] Replace the deprecated Node 20 action setups in `.github/workflows/tests.yml` and
      `.github/workflows/release.yml` once next-release work begins. Do not change the
      workflows as part of this ticket.
- [ ] Keep the repository's Node 22 project test runtime unless a verified requirement
      forces a separate change.
- [ ] Keep the self-hosted opt-in guards and runner settings for the staging integration
      and Playwright jobs intact. Do not move those jobs to hosted runners or weaken
      their conditions.
- [ ] Keep the tag-triggered release path intact: test preflight, version guard,
      archive preparation, archive verification, and publication behavior stay the
      same.
- [ ] Validate through the tag workflow on the next release: observe a successful
      `Create Release on Tag` run, confirm the test preflight stays green, and confirm
      no Node 20 deprecation annotations remain in any job.
- [ ] Record the workflow run ID and the absence of the warning in the work log before
      marking the ticket `done`.

## Notes

Ordering: first entry in the `next` block, immediately after the candidate block and
before `ASTCC-BUG-010`. This ticket is scheduled for the release after `v0.4.0`; it must
not be started while `next` reports the production release candidate ready.

Dependency: `ASTCC-TOOL-011` published `v0.4.0` and recorded the warning evidence.

## Work log

- 2026-12-10: Created the ticket from the `v0.4.0` tag workflow log. No workflow,
  plugin source, tag, or release artifact was changed.
