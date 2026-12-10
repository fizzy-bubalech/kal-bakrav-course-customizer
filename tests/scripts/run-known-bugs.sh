#!/usr/bin/env bash
# Run the expected-failure group and prove every failure is an owned ticket.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
report="$(mktemp)"
trap 'rm -f "$report"' EXIT

set +e
"$root/tests/vendor/bin/phpunit" \
    --configuration "$root/phpunit.xml.dist" \
    --no-coverage \
    --group known-bug \
    --log-junit "$report" \
    "$@"
status=$?
set -e

# A crash or configuration error can leave no report; the checker fails loudly.
php "$root/tests/scripts/check-known-bugs.php" "$report"

if [ "$status" -ne 1 ]; then
    echo "[known-bug] PHPUnit exited with status ${status}; expected 1 for expected failures." >&2
    exit 1
fi
