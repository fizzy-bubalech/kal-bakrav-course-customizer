#!/usr/bin/env bash
# Verify a release ZIP is a real plugin archive, not just a file with the right name.
#
# Usage: tests/release/verify-archive.sh <archive.zip> [plugin-directory]
set -euo pipefail

archive="${1:?Usage: tests/release/verify-archive.sh <archive.zip> [plugin-directory]}"
plugin_dir="${2:-course-customizer-php8.1}"
fail() {
    echo "[release] $*" >&2
    exit 1
}

[ -f "$archive" ] || fail "archive not found: $archive"

temp="$(mktemp -d)"
trap 'rm -rf "$temp"' EXIT
unzip -q "$archive" -d "$temp"

root="$temp/$plugin_dir"
[ -d "$root" ] || fail "archive must contain the plugin directory: $plugin_dir"

required=(
    "course-customizer-php8.1.php"
    "uninstall.php"
    "includes/class-astcc-admin.php"
    "includes/class-astcc-database-manager.php"
    "includes/class-astcc-quiz-handler.php"
    "includes/class-astcc-reports.php"
    "includes/class-astcc-shortcodes.php"
    "admin/partials/course-customizer-admin-display.php"
    "admin/js/course-customizer-exercises.js"
    "js/answer-checker-and-save.js"
    "js/vendor/chart.js/chart.min.js"
    "admin/vendor/dual-listbox/dual-listbox.js"
    "vendor/autoload.php"
    "vendor/composer/installed.php"
    "README.md"
    "LICENSE"
)
for relative in "${required[@]}"; do
    [ -f "$root/$relative" ] || fail "required release file is missing: $relative"
done

grep -q 'Plugin Name: Course Customizer' "$root/course-customizer-php8.1.php" \
    || fail "plugin header is missing from the main plugin file"

for forbidden in tests phpunit.xml.dist phpcs.xml.dist node_modules .git playwright; do
    [ ! -e "$root/$forbidden" ] || fail "development artifact leaked into the release: $forbidden"
done

php -r '
    require $argv[1] . "/vendor/autoload.php";
    if (!class_exists("PhpOffice\\PhpSpreadsheet\\Spreadsheet")) {
        fwrite(STDERR, "[release] Composer autoload cannot load PhpSpreadsheet\n");
        exit(1);
    }
    if (!class_exists("Symfony\\Component\\ExpressionLanguage\\ExpressionLanguage")) {
        fwrite(STDERR, "[release] Composer autoload cannot load ExpressionLanguage\n");
        exit(1);
    }
' "$root" || fail "Composer autoload smoke failed"

find "$root" -name '*.php' -print0 | xargs -0 -n1 -P4 php -l >/dev/null \
    || fail "release contains a PHP syntax error"

echo "[release] archive verified: $archive"
