# Ticket conventions for agents

- Source of truth: `docs/tickets/**/*.md`. One ticket per file.
- Read `docs/tickets/INDEX.md` or run `python3 scripts/tickets.py list --json`.
- Use `python3 scripts/tickets.py roadmap` and `python3 scripts/tickets.py next` for the
  explicit work queue. Never infer the next ticket from list sorting or priority alone.
- Add every new active ticket ID to `docs/tickets/roadmap.json` exactly once, in the
  intended queue position.
- Use `depends_on` for true prerequisites only. Ordering is the primary queue.
- Run `python3 scripts/tickets.py roadmap --validate` after editing the roadmap.
- Do not renumber, rename, or delete ticket files.
- Set `status: "in-progress"` before starting work.
- Keep `updated` current.
- Add dated notes under `## Work log`; do not rewrite the original evidence.
- Mark `done` only when the acceptance criteria are satisfied.
- Regenerate `INDEX.md` with `python3 scripts/tickets.py index` after bulk edits.
- Run `python3 -m unittest discover -s tests/python -v` after changing ticket tooling.
- No network, tokens, or external trackers are required.
