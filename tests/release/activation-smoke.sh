#!/usr/bin/env bash
# Optional manual WordPress activation smoke for a release archive.
#
# This writes to a staging WordPress installation. It requires explicit opt-in and
# must never be pointed at production.
#
# Lifecycle:
#   1. Check the opt-in, WordPress root, environment, shared host allow-list, archive,
#      and active plugin list before writing anything.
#   2. Find the original plugin in `wp plugin list --status=active`. Default basename:
#      `course-customizer-php8.1/course-customizer-php8.1.php`; override with
#      `ASTCC_ORIGINAL_PLUGIN` if staging uses a different folder/file.
#   3. Deactivate that original plugin, copy the artifact to a unique plugin folder,
#      activate the artifact, and verify that it is active.
#   4. On every exit path, restore the original plugin *before* deactivating the
#      artifact and deleting its folder/temp files. Cleanup uses `--skip-plugins` so
#      the artifact is not loaded while the original is reactivated.
#   5. Cleanup failures are reported and make the script fail. A failed reactivation
#      therefore never reports success or hides an inactive original plugin.
#
# Usage: tests/release/activation-smoke.sh <archive.zip> [plugin-directory]
set -euo pipefail

archive="${1:?Usage: tests/release/activation-smoke.sh <archive.zip> [plugin-directory]}"
plugin_dir="${2:-course-customizer-php8.1}"
original_plugin="${ASTCC_ORIGINAL_PLUGIN:-course-customizer-php8.1/course-customizer-php8.1.php}"

fail() {
    echo "[release] $*" >&2
    exit 1
}

[ "${ASTCC_ALLOW_DESTRUCTIVE_TESTS:-}" = "1" ] \
    || fail "Set ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 for the staging activation smoke."
[ -n "${WP_ROOT:-}" ] && [ -f "$WP_ROOT/wp-load.php" ] \
    || fail "Set WP_ROOT to a WordPress installation."
expected_root="${ASTCC_EXPECTED_WP_ROOT:-}"
[ -n "$expected_root" ] && [ "$(realpath "$WP_ROOT")" = "$(realpath "$expected_root")" ] \
    || fail "WP_ROOT must match ASTCC_EXPECTED_WP_ROOT."
case "${WP_ENVIRONMENT_TYPE:-}" in
    local|staging) ;;
    *) fail "WP_ENVIRONMENT_TYPE must be local or staging." ;;
esac
[ -f "$archive" ] || fail "archive not found: $archive"

command -v wp >/dev/null || fail "wp-cli is required."
wp eval 'exit(in_array(wp_get_environment_type(), ["local", "staging"], true) ? 0 : 1);' \
    --path="$WP_ROOT" >/dev/null \
    || fail "WordPress does not report a local or staging environment."

repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
require_staging="$repo_root/tests/fixtures/require-staging.php"
[ -f "$require_staging" ] || fail "shared staging guard is missing: $require_staging"
escaped_require="${require_staging//\'/\'\\\'\'}"
wp eval "require '${escaped_require}'; astcc_test_runtime();" \
    --path="$WP_ROOT" >/dev/null \
    || fail "Shared staging host guard rejected this site (check ASTCC_TEST_ALLOWED_HOSTS)."

active_plugins="$(wp plugin list --status=active --field=name --path="$WP_ROOT")" \
    || fail "Could not read the active plugin list."
original_name=""
while IFS= read -r active; do
    [ -n "$active" ] || continue
    case "$active" in
        "$original_plugin"|"${original_plugin%%/*}"|"${original_plugin##*/}")
            original_name="$active"
            break
            ;;
    esac
done <<< "$active_plugins"

original_was_active=0
if [ -n "$original_name" ]; then
    original_was_active=1
else
    echo "[release] original plugin is not active: $original_plugin" >&2
fi

temp="$(mktemp -d)"
slug="astcc-release-smoke-$$"
dest="$WP_ROOT/wp-content/plugins/$slug"
artifact_active=0
cleanup_status=0

cleanup() {
    local exit_status=$?
    set +e

    if [ "$original_was_active" -eq 1 ]; then
        if ! wp plugin is-active "$original_name" --skip-plugins --path="$WP_ROOT" >/dev/null 2>&1; then
            if ! wp plugin activate "$original_name" --skip-plugins --path="$WP_ROOT" >/dev/null 2>&1; then
                echo "[release] cleanup could not reactivate original plugin: $original_name" >&2
                cleanup_status=1
            fi
        fi
        if ! wp plugin is-active "$original_name" --skip-plugins --path="$WP_ROOT" >/dev/null 2>&1; then
            echo "[release] cleanup left original plugin inactive: $original_name" >&2
            cleanup_status=1
        fi
    fi

    # Only after the original state is restored may the artifact be deactivated and
    # its files removed.
    if [ "$artifact_active" -eq 1 ]; then
        if ! wp plugin deactivate "$slug" --skip-plugins --path="$WP_ROOT" >/dev/null 2>&1; then
            echo "[release] cleanup could not deactivate artifact plugin: $slug" >&2
            cleanup_status=1
        fi
        artifact_active=0
    fi

    rm -rf "$dest" "$temp" || {
        echo "[release] cleanup could not remove temporary plugin files." >&2
        cleanup_status=1
    }

    if [ "$cleanup_status" -ne 0 ]; then
        echo "[release] cleanup failed; inspect original plugin state manually." >&2
        if [ "$exit_status" -eq 0 ]; then
            exit_status=$cleanup_status
        fi
    fi

    exit "$exit_status"
}
trap cleanup EXIT

unzip -q "$archive" -d "$temp"
[ -d "$temp/$plugin_dir" ] || fail "archive has no $plugin_dir directory."
cp -R "$temp/$plugin_dir" "$dest"

if [ "$original_was_active" -eq 1 ]; then
    wp plugin deactivate "$original_name" --path="$WP_ROOT" >/dev/null \
        || fail "Could not deactivate original plugin: $original_name"
fi

if ! wp plugin activate "$slug" --path="$WP_ROOT" >/dev/null; then
    if wp plugin is-active "$slug" --skip-plugins --path="$WP_ROOT" >/dev/null 2>&1; then
        artifact_active=1
    fi
    fail "Artifact did not activate: $slug"
fi
artifact_active=1
wp plugin is-active "$slug" --path="$WP_ROOT" >/dev/null \
    || fail "Artifact is not active after activation: $slug"

echo "[release] activation smoke passed for $archive"
