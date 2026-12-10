#!/usr/bin/env bash
# Runs the integration suite inside the ddev web container against the staging site.
#
#   ddev exec bash /home/ast/Projects/kal-bakrav-course-customizer/tests/integration/run.sh
#   ddev exec bash .../run.sh --group known-bug
#
# Set REPO when the plugin checkout is mounted somewhere else.
set -euo pipefail

REPO="${REPO:-/home/ast/Projects/kal-bakrav-course-customizer}"
WP_ROOT="${WP_ROOT:-/var/www/html/public_html}"

if [[ "${ASTCC_ALLOW_DESTRUCTIVE_TESTS:-}" != "1" ]]; then
    echo "Set ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 for isolated staging tests." >&2
    exit 1
fi

cd "$WP_ROOT"

export ASTCC_ALLOW_DESTRUCTIVE_TESTS
export WP_ENVIRONMENT_TYPE="${WP_ENVIRONMENT_TYPE:-staging}"
export ASTCC_EXPECTED_WP_ROOT="${ASTCC_EXPECTED_WP_ROOT:-/var/www/html/public_html}"
export ASTCC_TEST_ALLOWED_HOSTS="${ASTCC_TEST_ALLOWED_HOSTS:-kalbakrav-co-il.ddev.site}"

WP_ROOT="$WP_ROOT" php "$REPO/tests/vendor/bin/phpunit" -c "$REPO/phpunit.integration.xml" "$@"
