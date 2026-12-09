# Ticket conventions for agents

- Source of truth: `docs/tickets/**/*.md`. One ticket per file.
- Read `docs/tickets/INDEX.md` or run `python3 scripts/tickets.py list --json`.
- Do not renumber, rename, or delete ticket files.
- Set `status: "in-progress"` before starting work.
- Keep `updated` current.
- Add dated notes under `## Work log`; do not rewrite the original evidence.
- Mark `done` only when the acceptance criteria are satisfied.
- Regenerate `INDEX.md` with `python3 scripts/tickets.py index` after bulk edits.
- No network, tokens, or external trackers are required.
