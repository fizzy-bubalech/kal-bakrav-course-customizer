---
id: "ASTCC-TOOL-008"
title: "Add declarative ticket roadmap and next command"
status: "done"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

Add a declarative ticket queue in `docs/tickets/roadmap.json`, with `roadmap` and
`next` CLI commands that use explicit config order instead of list sorting or
priority inference.

## Evidence

- `scripts/tickets.py:53` declares roadmap schema version 1 and terminal statuses.
- `scripts/tickets.py:347` loads and validates `docs/tickets/roadmap.json`.
- `scripts/tickets.py:442` builds ordered rows with eligibility and dependency state.
- `scripts/tickets.py:488` implements `roadmap` plus `roadmap --validate`.
- `scripts/tickets.py:534` implements `next` with human and JSON output.
- `docs/tickets/roadmap.json` lists all 44 current tickets exactly once.
- `tests/python/test_roadmap.py` covers eligibility, dependencies, duplicates,
  missing active tickets, cycles, invalid config, and no-eligible-ticket cases.
- `.github/workflows/tests.yml:31` runs the Python tooling tests in CI.
- `justfile:77` adds `roadmap`, `roadmap-validate`, and `next` recipes.

## Acceptance criteria

- [x] `python3 scripts/tickets.py roadmap` prints the config order with status and
  eligibility, distinguishing `blocked`, `needs-info`, and unsatisfied dependencies.
- [x] `python3 scripts/tickets.py next` picks the first eligible `open` or
  `in-progress` ticket in explicit config order. It never sorts by priority.
- [x] `next` skips `done`, `wontfix`, `blocked`, `needs-info`, and tickets whose
  dependencies are not `done` or `wontfix`.
- [x] `roadmap --json`, `next --json`, and `roadmap --validate` work.
- [x] Validation rejects unknown IDs, duplicate IDs, active tickets missing from the
  config, unknown or unordered dependencies, dependency cycles, and invalid schema.
  Done tickets may appear in the config or be omitted.
- [x] Config schema is `schema_version: 1` with an `order` array of
  `{id, depends_on}` objects. The implementation uses only the Python standard library.
- [x] All 44 current ticket IDs appear exactly once, including `ASTCC-TOOL-008`.
- [x] Unit tests pass with `python3 -m unittest discover -s tests/python -v`.
- [x] CI, justfile, top-level `AGENTS.md`, ticket `README.md`, ticket `AGENTS.md`, and
  top-level `README.md` document the roadmap workflow.

## Work log

- 2026-12-10: Implemented stdlib-only roadmap loading, validation, ordered output,
  `next` selection, and JSON forms in `scripts/tickets.py`.
- 2026-12-10: Added `docs/tickets/roadmap.json` with all 44 tickets. P0 work comes
  first, `ASTCC-TOOL-008` follows P0, then P1 data/security work, `ASTCC-TOOL-005`
  before `ASTCC-TOOL-002`, and remaining tickets by priority.
- 2026-12-10: Added 19 subtests in `tests/python/test_roadmap.py`, a CI step, three
  justfile recipes, and documentation updates.
- 2026-12-10: Ran unit tests, ticket smoke commands, roadmap validation, and diff
  checks. All passed.
