#!/usr/bin/env bash
# Fixture snapshots for the staging database.
#
#   ddev exec bash tests/fixtures/snapshot.sh create e2e-baseline
#   ddev exec bash tests/fixtures/snapshot.sh restore e2e-baseline
#   ddev exec bash tests/fixtures/snapshot.sh list
#
# Create the baseline after running tests/fixtures/seed.php, so every restore
# contains the E2E accounts and course enrolment.
set -euo pipefail

action="${1:-}"
name="${2:-e2e-baseline}"

case "$action" in
    create)
        ddev snapshot --name "$name"
        ;;
    restore)
        ddev snapshot restore "$name"
        ;;
    list)
        ddev snapshot list
        ;;
    *)
        echo "usage: $0 create|restore|list [name]" >&2
        exit 2
        ;;
esac
