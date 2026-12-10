# Ticket conventions for agents

- Source of truth: `docs/tickets/**/*.md`. One ticket per file.
- Read `docs/tickets/INDEX.md` or run `python3 scripts/tickets.py list --json`.
- Use `python3 scripts/tickets.py roadmap` and `python3 scripts/tickets.py next` for the
  explicit work queue. Never infer the next ticket from list sorting or priority alone.
- `docs/tickets/roadmap.json` is schema version 2. Every active ticket appears exactly
  once with `release: "candidate"` or `release: "next"`. `current_release` must be
  `candidate`, and candidate entries must form one contiguous block before the
  next-release boundary.
- `next` considers candidate tickets only. When it reports the production release
  candidate ready, do not start `next`-release work; ship the candidate first.
- Put release-blocking security and correctness work in the candidate block. Put work
  intended for the following release in the `next` block.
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
