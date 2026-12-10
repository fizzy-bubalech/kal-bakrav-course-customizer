---
id: "ASTCC-TOOL-009"
title: "Separate release candidate from next-release roadmap"
status: "done"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

The roadmap has one flat queue, so `next` can start next-release work as soon as the
production candidate is complete. Add explicit release membership to the roadmap schema,
make `next` candidate-only, and report the production candidate as ready instead of
silently selecting `next` work.

## Evidence

- `scripts/tickets.py:53-61` declares the roadmap schema and release-membership constants.
- `scripts/tickets.py:352` validates `roadmap.json` including release membership and
  the candidate/next boundary.
- `scripts/tickets.py:483` builds candidate-only eligibility and candidate readiness.
- `scripts/tickets.py:548` and `scripts/tickets.py:573` print the labelled candidate and
  next-release sections.
- `scripts/tickets.py:628` selects a candidate ticket or reports the production
  candidate ready.
- `docs/tickets/roadmap.json` mixes candidate and next-release work in one order.
- `tests/python/test_roadmap.py` has no release-boundary or candidate-readiness coverage.

## Acceptance criteria

- [x] `roadmap.json` uses schema version 2 with top-level `current_release` and a
  required `release` value of `candidate` or `next` on every entry.
- [x] Candidate entries form one contiguous block. A `candidate` entry after the
  `next-release` boundary fails validation.
- [x] Missing or invalid `release`, an unknown `current_release`, and an empty
  candidate block fail validation with a clear error.
- [x] `next` considers only `candidate` tickets. It preserves existing order,
  dependency, and blocked/needs-info behavior for those tickets.
- [x] When every candidate ticket is `done` or `wontfix`, `next` reports the
  production candidate ready and never selects a `next-release` ticket.
- [x] Human and JSON `roadmap` output visibly label and separate the production
  release candidate from the next release.
- [x] `roadmap --validate`, `roadmap --json`, and `next --json` expose release
  membership and candidate readiness.
- [x] Python tests cover the release boundary, candidate-only selection, readiness,
  and the schema validation failures. Previous roadmap behavior still passes.
- [x] Documentation, `INDEX.md`, and the just recipes describe the release boundary.
- [x] `python3 -m unittest discover -s tests/python -v` and
  `python3 scripts/tickets.py roadmap --validate` pass.

## Work log

- 2026-12-10: Started release-boundary schema and candidate-only selection work.
- 2026-12-10: Added roadmap schema version 2 with `current_release`, required
  per-entry `release`, contiguous candidate block validation, and candidate readiness.
- 2026-12-10: `next` now selects candidate tickets only and reports
  `production release candidate ready` when the candidate block is terminal.
  `roadmap` prints labelled candidate and next-release sections, and JSON exposes
  `candidate_tickets`, `next_release_tickets`, and `production_candidate_ready`.
- 2026-12-10: Marked 32 tickets as candidate and 13 as next release. Promoted
  `ASTCC-SEC-006` to p1 as release-blocking XSS work. Added `ASTCC-TOOL-009` to the
  candidate block. `ASTCC-BUG-002`, `ASTCC-TOOL-005`, and `ASTCC-TOOL-006` keep their
  existing status.
- 2026-12-10: Added release-boundary tests, documented the schema migration, added
  `roadmap-json`/`next-json` just recipes, and regenerated `INDEX.md`.
- 2026-12-10: Ran 27 Python tests, `roadmap --validate`, `roadmap --json`,
  `next --json`, a temporary all-candidates-done readiness check, `py_compile`, and
  `git diff --check`. All passed.
