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

# Promote dev to main. Bump the version and tag before running this.
release:
  git fetch --all
  git checkout main
  git merge --no-ff dev
  git push origin main
  git checkout dev
  git merge main
  git push origin dev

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
