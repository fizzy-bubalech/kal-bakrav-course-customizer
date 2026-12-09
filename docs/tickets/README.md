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
```

`list --json` is the machine-readable form if OpenCode needs structured output.

## Editing by hand

Edit the frontmatter or body directly. Keep `updated` current. Run `index` after bulk changes.

## Workflow

1. Pick from `INDEX.md` or `tickets.py list --priority p0`.
2. Mark `in-progress` when starting.
3. Add dated notes under `## Work log`.
4. Mark `done` only when the acceptance criteria are met.
5. Regenerate `INDEX.md`.

## Relationship to `docs/tech-debt/`

`docs/tech-debt/*.md` is the read-only analysis snapshot. `docs/tickets/` is the working tracker. The old GitHub JSON payloads and creator script were removed.
