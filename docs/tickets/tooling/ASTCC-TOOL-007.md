---
id: "ASTCC-TOOL-007"
title: "Prevent test suites from mutating production"
status: "done"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

Integration and E2E helpers perform inserts, deletes, snapshots, and ALTER statements but use only
comments to warn against production. A mistyped URL, root, or project path can destroy real data.

## Evidence

- `tests/integration/bootstrap.php:20-31` trusts `WP_ROOT` without an environment assertion.
- `playwright/helpers/db.ts:78-103` deletes results and LearnDash history for an entire user.
- `playwright/global-setup.ts:53-59` can restore a database snapshot.

## Acceptance criteria

- Require a local/staging WordPress environment and an explicit destructive-test opt-in.
- Restrict browser tests to approved local/staging hosts and dedicated fixture users.
- Refuse production URLs, unsafe roots, and non-dedicated accounts before any mutation.
- Document the required environment and emergency behavior.
- Negative tests or dry runs prove unsafe configurations stop before SQL or snapshot restore.

## Work log

### 2026-12-10

- Registered the safety gap found during audit; no destructive suite was run during that audit.
- Added pre-bootstrap integration checks for explicit opt-in, environment, and exact roots.
- Added loaded-WordPress environment and allowed-host checks shared by integration and seed fixtures.
- Added browser host, opt-in, fixture-user, and student-identity guards before every WP-CLI call.
- Guarded snapshot create/restore and document-only `list` remains non-destructive.
- Added four PHPUnit safety tests and direct Node checks for missing opt-in, production hosts,
  and real-learner rejection. Unsafe integration and snapshot dry runs exit 1 before mutation.
- Updated CI environment declarations, E2E example, integration, seed, and snapshot instructions.
