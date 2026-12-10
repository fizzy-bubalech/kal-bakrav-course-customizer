# Course Customizer — agent notes

## Project

WordPress plugin for LearnDash course customization.

- Main plugin file: `src/course-customizer-php8.1.php`
- PHP classes: `src/includes/`
- Admin UI/JS/CSS: `src/admin/`
- Front-end assets: `src/js/` and `src/includes/js/`
- Composer dependencies: `src/composer.json`
- Tests and static analysis live in `tests/`; see `tests/README.md`.
  Install once: `php src/composer.phar install --working-dir=tests`.
  Run: `./tests/vendor/bin/phpunit`,
  `./tests/vendor/bin/phpstan analyse --memory-limit=1G`,
  `./tests/vendor/bin/phpcs --standard=phpcs.xml.dist -n`,
  `npm run test:js`, `php tests/fuzz/fuzz.php`.
  E2E and integration suites need ddev staging: `npx playwright test` and
  `ddev exec bash tests/integration/run.sh`.

## Roles and access

- The maintainer is a **developer, not the site owner**. The plugin was written for the owner.
- The site owner is a non-technical business owner. The site is hosted and managed by a
  non-technical hosting company on the uPress platform.
- Production access: WordPress admin UI plus no-password SSH to the site account
  (`kalbakra@s-vps-il-1046.upress.host`). No hosting-panel, database-console, or
  root access.
- Releases are installed manually by the developer via
  **Plugins → Add New → Upload Plugin**.
- Ask the host or owner for anything outside that access, in plain business language
  ("a `.sql` file of the database", "a full backup link"), never in technical jargon.

## Production stack

Keep these in sync with the staging site. Verify on the server, do not guess.

| Item | Value |
| --- | --- |
| PHP | 8.3.x |
| Database | MariaDB 10.6.x |
| WordPress | 7.2 |
| Table prefix | `ini_` |
| LearnDash | 4.22.x |
| Theme | `hello-theme-child-master` |
| Object cache | uPress Memcached drop-in (`wp-content/object-cache.php`) |
| PHP limits | memory 256M, upload/post 64M, `max_execution_time` 0 |

The plugin itself must declare `Requires PHP: 8.3` and target PHP 8.3, not 8.1.
Tests and CI must run on the production PHP minor.

## Branch and release workflow

- `dev` is the working branch. All ticket work is committed there.
- `main` is release-only. It must not carry work that `dev` does not have.
- One commit per ticket, with the ticket ID in the subject:
  `fix(ASTCC-SEC-001): remove debug logging`.
- Promotion: `git checkout main && git merge --no-ff dev`, then bump version, update the
  README changelog, tag, push, and merge back into `dev`.
- Never use the old destructive `dev2main` recipe (copy `dev` over `main` with
  `git rm -rf .`). It discards history and silently drops `workflow-scripts/`.
- Version bumps happen at release, never per commit. Production and `dev` must never
  share a version number with different code.
- `workflow-scripts/` is dev-only local tooling and is not part of the release.

## Local staging

- Staging runs in ddev, matching the production PHP and MariaDB minor versions.
- The site lives outside this repository, at `~/Projects/kalbakrav.co.il/public_html`.
- The plugin in staging is a symlink to this repository's `src/`, never a copy.
- Database dumps and `wp-content` archives contain real student data. Keep them outside
  the repository, never commit them, never attach them to a ticket, and delete any
  server-side export after transfer.

## Tickets are the source of truth

Local Markdown tickets live in `docs/tickets/`. No GitHub, no network, no tokens.

```bash
just tickets
just tickets-p0
just ticket ASTCC-SEC-001
just start ASTCC-SEC-001
just done ASTCC-SEC-001
just tickets-index
just roadmap
just roadmap-validate
just next
```

Equivalent direct commands:

```bash
python3 scripts/tickets.py list --priority p0
python3 scripts/tickets.py show ASTCC-SEC-001
python3 scripts/tickets.py start ASTCC-SEC-001
python3 scripts/tickets.py list --json
python3 scripts/tickets.py roadmap
python3 scripts/tickets.py roadmap --validate
python3 scripts/tickets.py next --json
```

Rules:

- One ticket per file. Never renumber, rename, or delete a ticket.
- `docs/tickets/roadmap.json` is the explicit work queue. Use `roadmap`/`next`;
  never infer the next ticket from list sorting or priority alone.
- The roadmap schema is version 2. Every entry needs `release: "candidate"` or
  `release: "next"`, and `current_release` must be `candidate`. Candidate entries form
  one contiguous block before the next-release boundary.
- `next` considers candidate tickets only. When it reports the production release
  candidate ready, ship the release; do not start next-release work.
- Add every new active ticket ID to `roadmap.json` exactly once, in the intended
  release block and order.
- Use `depends_on` only for true prerequisites; ordering is the primary queue.
- Run `roadmap --validate` after changing `roadmap.json`.
- Set `status: "in-progress"` before starting work.
- Keep `updated` current.
- Add dated notes under `## Work log`; do not rewrite original evidence.
- Mark `done` only when acceptance criteria are met.
- Regenerate `INDEX.md` after bulk edits: `just tickets-index`.
- Run `python3 -m unittest discover -s tests/python -v` after ticket tooling changes.
- Read `docs/tickets/AGENTS.md` and `docs/tickets/README.md` before changing ticket format.

## Analysis snapshot

`docs/tech-debt/*.md` is the original read-only analysis. It is not the working tracker. Tickets in `docs/tickets/` are derived from it.

## Conventions

- Target PHP 8.3+ and WordPress 7.2+ (the code uses `%i` in `$wpdb->prepare`).
- Escape output: `esc_html`, `esc_attr`, `wp_kses_post`, `wp_json_encode`.
- Never trust client validation; validate and authorize in PHP.
- Avoid `error_log()` of request bodies, answers, nonces, or expressions.
- Keep ticket evidence as `path:line` references.
- Do not introduce external issue trackers or credentials.
