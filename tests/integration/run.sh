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

cd "$WP_ROOT"

WP_ROOT="$WP_ROOT" php "$REPO/tests/vendor/bin/phpunit" -c "$REPO/phpunit.integration.xml" "$@"
