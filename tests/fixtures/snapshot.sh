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
project_dir="${DDEV_PROJECT_DIR:-$HOME/Projects/kalbakrav.co.il}"
expected_project_dir="${ASTCC_EXPECTED_DDEV_PROJECT_DIR:-$HOME/Projects/kalbakrav.co.il}"

if [[ "$action" == "create" || "$action" == "restore" ]]; then
    if [[ "${ASTCC_ALLOW_DESTRUCTIVE_TESTS:-}" != "1" ]]; then
        echo "Set ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 for isolated staging snapshots." >&2
        exit 1
    fi
    if [[ "$(realpath "$project_dir")" != "$(realpath "$expected_project_dir")" ]]; then
        echo "DDEV_PROJECT_DIR does not match ASTCC_EXPECTED_DDEV_PROJECT_DIR." >&2
        exit 1
    fi
    cd "$expected_project_dir"
fi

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
