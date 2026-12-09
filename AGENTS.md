# Course Customizer — agent notes

## Project

WordPress plugin for LearnDash course customization.

- Main plugin file: `src/course-customizer-php8.1.php`
- PHP classes: `src/includes/`
- Admin UI/JS/CSS: `src/admin/`
- Front-end assets: `src/js/` and `src/includes/js/`
- Composer dependencies: `src/composer.json`
- No test suite or static analysis yet. See `docs/tech-debt/05-tooling-upgrades.md`.

## Tickets are the source of truth

Local Markdown tickets live in `docs/tickets/`. No GitHub, no network, no tokens.

```bash
just tickets
just tickets-p0
just ticket ASTCC-SEC-001
just start ASTCC-SEC-001
just done ASTCC-SEC-001
just tickets-index
```

Equivalent direct commands:

```bash
python3 scripts/tickets.py list --priority p0
python3 scripts/tickets.py show ASTCC-SEC-001
python3 scripts/tickets.py start ASTCC-SEC-001
python3 scripts/tickets.py list --json
```

Rules:

- One ticket per file. Never renumber, rename, or delete a ticket.
- Set `status: "in-progress"` before starting work.
- Keep `updated` current.
- Add dated notes under `## Work log`; do not rewrite original evidence.
- Mark `done` only when acceptance criteria are met.
- Regenerate `INDEX.md` after bulk edits: `just tickets-index`.
- Read `docs/tickets/AGENTS.md` and `docs/tickets/README.md` before changing ticket format.

## Analysis snapshot

`docs/tech-debt/*.md` is the original read-only analysis. It is not the working tracker. Tickets in `docs/tickets/` are derived from it.

## Conventions

- Target PHP 8.1+ and WordPress 6.2+ (the code uses `%i` in `$wpdb->prepare`).
- Escape output: `esc_html`, `esc_attr`, `wp_kses_post`, `wp_json_encode`.
- Never trust client validation; validate and authorize in PHP.
- Avoid `error_log()` of request bodies, answers, nonces, or expressions.
- Keep ticket evidence as `path:line` references.
- Do not introduce external issue trackers or credentials.
