_default: 
  @just -l
[working-directory: '/home/ast/Projects/kalbakrav.co.il']
up:
    sudo systemctl start docker
    ddev start

[working-directory: '/home/ast/Projects/kalbakrav.co.il']
down:
    ddev stop
    sudo systemctl stop docker
    sudo systemctl stop docker.socket

[working-directory: '/home/ast/Projects/kalbakrav.co.il']
restart:
    ddev restart

# Sync the current checkout's src/ into the local ddev staging plugin copy
sync:
    #!/usr/bin/env bash
    set -euo pipefail
    repo="{{justfile_directory()}}"
    dest="$HOME/Projects/kalbakrav.co.il/public_html/wp-content/plugins/course-customizer-php8.1"
    if [[ -L "$dest" ]]; then
        echo "Refusing: $dest is a symlink. Remove it first: rm $dest" >&2
        exit 1
    fi
    branch="$(git -C "$repo" branch --show-current)"
    if [[ "$branch" != "dev" ]]; then
        echo "Warning: current branch is '$branch', not 'dev'." >&2
    fi
    if [[ -d "$dest" ]]; then
        rsync -a --delete "$repo/src/" "$dest/"
    else
        cp -a "$repo/src" "$dest"
    fi
    echo "Synced $branch src/ to $dest"

# Promote dev to main. Bump the version and tag before running this.
release:
  git fetch --all
  git checkout main
  git merge --no-ff dev
  git push origin main
  git checkout dev
  git merge main
  git push origin dev

# Graduate a stable release or release candidate. Dry-run unless --push is passed.
graduate target *flags:
    bash workflow-scripts/graduate-release.sh {{target}} {{flags}}

# Alias for release-candidate graduation. Still a dry run unless --push is passed.
rc-graduate target *flags:
    bash workflow-scripts/graduate-release.sh {{target}} {{flags}}

# List all tickets
tickets:
    python3 scripts/tickets.py list

# List open tickets
tickets-open:
    python3 scripts/tickets.py list --status open

# List P0 tickets
tickets-p0:
    python3 scripts/tickets.py list --priority p0

# Machine-readable ticket list
tickets-json:
    python3 scripts/tickets.py list --json

# Show one ticket
ticket id:
    python3 scripts/tickets.py show {{id}}

# Mark a ticket in progress
start id:
    python3 scripts/tickets.py start {{id}}

# Mark a ticket done
done id:
    python3 scripts/tickets.py done {{id}}

# Mark a ticket blocked
block id:
    python3 scripts/tickets.py block {{id}}

# Reopen a ticket
reopen id:
    python3 scripts/tickets.py reopen {{id}}

# Create a new ticket
new title type="bug":
    python3 scripts/tickets.py new "{{title}}" --type {{type}}

# Regenerate docs/tickets/INDEX.md
tickets-index:
    python3 scripts/tickets.py index

# Ticket counts by field
tickets-stats:
    python3 scripts/tickets.py stats

# Show the ordered ticket roadmap
roadmap:
    python3 scripts/tickets.py roadmap

# Machine-readable roadmap with candidate/next release separation
roadmap-json:
    python3 scripts/tickets.py roadmap --json

# Validate docs/tickets/roadmap.json
roadmap-validate:
    python3 scripts/tickets.py roadmap --validate

# Show the next eligible ticket in roadmap order
next:
    python3 scripts/tickets.py next

# Machine-readable next candidate ticket or production-ready status
next-json:
    python3 scripts/tickets.py next --json

# Run the default unit and static suite
test-unit:
    ./tests/vendor/bin/phpunit --no-coverage

# Run the expected-failure group and verify every failure owns a ticket
test-known-bugs:
    bash tests/scripts/run-known-bugs.sh

# Run frontend JavaScript tests
test-node:
    npm run test:js

# Run Python ticket-tooling tests
test-python:
    python3 -m unittest discover -s tests/python -v

# Validate the ticket roadmap
test-roadmap:
    python3 scripts/tickets.py roadmap --validate

# Run PHPStan and PHPCS
test-static:
    ./tests/vendor/bin/phpstan analyse --no-progress --memory-limit=1G
    ./tests/vendor/bin/phpcs --standard=phpcs.xml.dist -n -q

# Run the fast fuzz pass
test-fuzz:
    php tests/fuzz/fuzz.php --iterations=50000 --seed=1

# Run every host-only check used by the default CI job
test:
    @just test-unit
    @just test-node
    @just test-python
    @just test-roadmap
    @just test-static
    @just test-fuzz

# Run integration tests inside the local ddev staging site
test-integration:
    cd ~/Projects/kalbakrav.co.il && ddev exec bash -lc 'REPO="{{justfile_directory()}}" WP_ROOT=/var/www/html/public_html ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 WP_ENVIRONMENT_TYPE=staging bash "{{justfile_directory()}}/tests/integration/run.sh"'

# Run Playwright against the local ddev staging site
test-e2e:
    bash -lc 'set -a; . playwright/.env; set +a; npx playwright test'

# Verify a built release ZIP before publishing
release-verify archive:
    bash tests/release/verify-archive.sh {{archive}} course-customizer-php8.1
