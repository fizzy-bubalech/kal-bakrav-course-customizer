# Local tickets

100% local. Plain Markdown files. No network, no tokens, no database, no agent required.

Each ticket is one file with YAML frontmatter and a Markdown body. OpenCode, your editor, `grep`, and `git` all work on them directly.

## Layout

```
docs/tickets/
  INDEX.md                 generated overview
  security/ASTCC-SEC-*.md
  bugs/ASTCC-BUG-*.md
  performance/ASTCC-PERF-*.md
  architecture/ASTCC-ARCH-*.md
  tooling/ASTCC-TOOL-*.md
```

## Frontmatter

```yaml
---
id: "ASTCC-SEC-001"
title: "Remove debug logging and PII leaks"
status: "open"
priority: "p0"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-09"
---
```

Statuses: `open`, `in-progress`, `blocked`, `needs-info`, `done`, `wontfix`.

Priorities: `p0`, `p1`, `p2`, `p3`.

## CLI

Stdlib-only Python:

```bash
python3 scripts/tickets.py list
python3 scripts/tickets.py list --status open
python3 scripts/tickets.py list --priority p0
python3 scripts/tickets.py list --type security --json
python3 scripts/tickets.py show ASTCC-SEC-001
python3 scripts/tickets.py start ASTCC-SEC-001
python3 scripts/tickets.py done ASTCC-SEC-001
python3 scripts/tickets.py set ASTCC-SEC-001 priority p1
python3 scripts/tickets.py new "Fix the thing" --type bug --priority p2
python3 scripts/tickets.py index
python3 scripts/tickets.py stats
python3 scripts/tickets.py roadmap
python3 scripts/tickets.py roadmap --validate
python3 scripts/tickets.py next
python3 scripts/tickets.py next --json
```

`list --json`, `roadmap --json`, and `next --json` are the machine-readable forms if OpenCode needs structured output.

## Roadmap

`roadmap.json` is the explicit work queue with an explicit release boundary. The list
sort order and priority field do not choose the next ticket; the order in this file does.

```json
{
  "schema_version": 2,
  "current_release": "candidate",
  "order": [
    {"id": "ASTCC-BUG-001", "release": "candidate", "depends_on": []},
    {"id": "ASTCC-BUG-002", "release": "candidate", "depends_on": []},
    {"id": "ASTCC-BUG-010", "release": "next", "depends_on": []}
  ]
}
```

Rules:

- Include every active ticket ID exactly once.
- Done and `wontfix` tickets may stay in the order for history, or be omitted.
- Every ID must exist as a ticket. Deleted ticket IDs fail validation.
- Every entry must declare `release: "candidate"` or `release: "next"`.
- Candidate entries form one contiguous block at the start. The first `next` entry is
  the release boundary; a `candidate` entry after it fails validation.
- `current_release` names the active production membership. Only `"candidate"` is valid
  today; an unknown value fails validation.
- `depends_on` lists true prerequisites only. Ordering is the primary queue.
- Dependencies must also appear in `order`.
- Release-blocking work goes in the candidate block. Work intended for after the
  candidate ships goes in the `next` block.

Migration from schema version 1: set `"schema_version": 2`, add
`"current_release": "candidate"`, add `"release": "candidate"` to every existing entry,
then move later work after the boundary with `"release": "next"`. Version 1 configs are
rejected, not silently interpreted.

`roadmap` prints two labelled sections: `PRODUCTION RELEASE CANDIDATE` and
`NEXT RELEASE (locked until candidate ships)`. Candidate rows use eligibility values
`next`, `ready`, `done`, `wontfix`, `blocked`, `needs-info`, or
`deps-unmet: <ID> (<status>)`. Next-release rows show `next-release` until they are
promoted into the candidate block.

`next` prints the first eligible `open` or `in-progress` candidate ticket. It skips
terminal tickets, `blocked`, `needs-info`, and tickets with dependencies that are not
`done` or `wontfix`. It never selects a `next`-release ticket. When every candidate
ticket is `done` or `wontfix`, `next` prints `production release candidate ready` and
does not start next-release work.

Validation fails with a nonzero exit code for unknown IDs, duplicate IDs, missing
release values, invalid release values, an unknown `current_release`, an empty candidate
block, a candidate entry after the boundary, active tickets missing from the config,
dependencies outside the order, cycles, or an invalid schema. Run it in CI with
`just roadmap-validate`.

Python tooling tests live in `tests/python/`:

```bash
python3 -m unittest discover -s tests/python -v
```

## Editing by hand

Edit the frontmatter or body directly. Keep `updated` current. Run `index` after bulk changes.

## Workflow

1. Run `python3 scripts/tickets.py next` (or `just next`) for the next eligible
   candidate ticket. When it reports the production candidate ready, ship the release
   instead of starting next-release work.
2. Add new ticket IDs to `docs/tickets/roadmap.json` in the intended order and release
   block.
3. Mark `in-progress` when starting.
4. Add dated notes under `## Work log`.
5. Mark `done` only when the acceptance criteria are met.
6. Regenerate `INDEX.md` and run `roadmap --validate`.

## Relationship to `docs/tech-debt/`

`docs/tech-debt/*.md` is the read-only analysis snapshot. `docs/tickets/` is the working tracker. The old GitHub JSON payloads and creator script were removed.
