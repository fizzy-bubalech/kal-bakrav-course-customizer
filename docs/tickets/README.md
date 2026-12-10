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

`roadmap.json` is the explicit work queue. The list sort order and priority field do not choose the next ticket; the order in this file does.

```json
{
  "schema_version": 1,
  "order": [
    {"id": "ASTCC-BUG-001", "depends_on": []},
    {"id": "ASTCC-BUG-002", "depends_on": []},
    {"id": "ASTCC-PERF-001", "depends_on": ["ASTCC-BUG-004"]}
  ]
}
```

Rules:

- Include every active ticket ID exactly once.
- Done and `wontfix` tickets may stay in the order for history, or be omitted.
- Every ID must exist as a ticket. Deleted ticket IDs fail validation.
- `depends_on` lists true prerequisites only. Ordering is the primary queue.
- Dependencies must also appear in `order`.

`roadmap` shows every ticket in config order with its status and eligibility:
`next`, `ready`, `done`, `wontfix`, `blocked`, `needs-info`, or
`deps-unmet: <ID> (<status>)`. `next` prints the first eligible `open` or
`in-progress` ticket. It skips terminal tickets, `blocked`, `needs-info`, and
tickets with dependencies that are not `done` or `wontfix`.

Validation fails with a nonzero exit code for unknown IDs, duplicate IDs, active
tickets missing from the config, dependencies outside the order, cycles, or an
invalid schema. Run it in CI with `just roadmap-validate`.

Python tooling tests live in `tests/python/`:

```bash
python3 -m unittest discover -s tests/python -v
```

## Editing by hand

Edit the frontmatter or body directly. Keep `updated` current. Run `index` after bulk changes.

## Workflow

1. Run `python3 scripts/tickets.py next` (or `just next`) for the next eligible ticket.
2. Add new ticket IDs to `docs/tickets/roadmap.json` in the intended order.
3. Mark `in-progress` when starting.
4. Add dated notes under `## Work log`.
5. Mark `done` only when the acceptance criteria are met.
6. Regenerate `INDEX.md` and run `roadmap --validate`.

## Relationship to `docs/tech-debt/`

`docs/tech-debt/*.md` is the read-only analysis snapshot. `docs/tickets/` is the working tracker. The old GitHub JSON payloads and creator script were removed.
