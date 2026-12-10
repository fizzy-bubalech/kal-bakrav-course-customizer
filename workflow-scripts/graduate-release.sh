#!/usr/bin/env bash
# Graduate a release or release candidate from dev to main.
#
# The default mode is a read-only dry run. It prints the concrete steps and does
# not check out a branch, change a file, create a tag, or contact a remote for a
# write. --prepare-only performs the local merge, version bump, commit, tests,
# package verification, and annotated tag without pushing. --push is the explicit
# user opt-in that also pushes main, the tag, and the fast-forwarded dev branch.
#
# This script never uses a publication API. It never resets, stashes, force-pushes,
# or deletes branches/tags. It never starts Docker or ddev by itself: if ddev is
# stopped, run `just up` first.
#
# Usage:
#   workflow-scripts/graduate-release.sh vX.Y.Z
#   workflow-scripts/graduate-release.sh vX.Y.Z-rcN
#   workflow-scripts/graduate-release.sh vX.Y.Z-rcN --prepare-only
#   workflow-scripts/graduate-release.sh vX.Y.Z --push
#
# The version is mandatory. Stable releases use vX.Y.Z. Release candidates use
# vX.Y.Z-rcN with a nonnegative integer N.
set -Eeuo pipefail
IFS=$'\n\t'

SCRIPT_PATH="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/$(basename "${BASH_SOURCE[0]}")"
REPO_ROOT="$(cd "$(dirname "$SCRIPT_PATH")/.." && pwd)"
cd "$REPO_ROOT"

readonly PLUGIN_SLUG="course-customizer-php8.1"
readonly PLUGIN_FILE="src/course-customizer-php8.1.php"
readonly README_FILE="README.md"
readonly EXPECTED_BRANCH="dev"
readonly CHECK_VERSION="tests/release/check_version.py"
readonly VERIFY_ARCHIVE="tests/release/verify-archive.sh"
readonly ACTIVATION_SMOKE="tests/release/activation-smoke.sh"
readonly REMOTE="${ASTCC_RELEASE_REMOTE:-origin}"
readonly STAGING_PROJECT="${ASTCC_STAGING_PROJECT:-$HOME/Projects/kalbakrav.co.il}"
readonly STAGING_WP_ROOT="${ASTCC_STAGING_WP_ROOT:-/var/www/html/public_html}"
readonly STAGING_HOSTS="${ASTCC_TEST_ALLOWED_HOSTS:-kalbakrav-co-il.ddev.site}"
readonly STAGING_PLUGIN="$STAGING_PROJECT/wp-content/plugins/$PLUGIN_SLUG"
readonly FIXTURE_USERS="${E2E_FIXTURE_USERS:-e2e_student,e2e_admin}"

MODE="dry-run"
TARGET=""
CURRENT_STAGE="argument parsing"
BUILD_ROOT=""

usage() {
    cat <<'EOF'
Usage: workflow-scripts/graduate-release.sh <version> [--prepare-only | --push]

  <version>        Required. vX.Y.Z for a stable release, or vX.Y.Z-rcN for a
                   release candidate, where N is a nonnegative integer.
  --prepare-only   Run all local checks, merge dev into main, bump versions,
                   commit, verify, package, and create the annotated tag locally.
                   Never pushes.
  --push           Same local preparation, then push main and the tag, fast-forward
                   dev to main, and push dev. This is the explicit publication
                   opt-in. This script never calls a publication API.
  --help           Show this help.

With no mode option the script is a dry run: it performs read-only safety checks
and prints every step. It does not change the checkout, create a tag, or push.
EOF
}

info() { printf '[graduate] %s\n' "$*"; }
stage() {
    CURRENT_STAGE="$*"
    printf '\n[graduate] == %s ==\n' "$*"
}
die() {
    printf '[graduate] error: %s\n' "$*" >&2
    exit 1
}
run() {
    printf '[graduate] run:'
    printf ' %q' "$@"
    printf '\n'
    "$@"
}
run_in_staging() {
    printf '[graduate] run (ddev):'
    printf ' %q' "$@"
    printf '\n'
    ( cd "$STAGING_PROJECT" && "$@" )
}

cleanup() {
    if [[ -n "$BUILD_ROOT" && -d "$BUILD_ROOT" ]]; then
        rm -rf -- "$BUILD_ROOT"
    fi
}

on_exit() {
    local status=$?
    if [[ "$status" -ne 0 ]]; then
        printf '\n[graduate] FAILED during: %s\n' "$CURRENT_STAGE" >&2
        printf '[graduate] No success message was printed. Inspect the state with:\n' >&2
        printf '  git status\n  git branch --show-current\n  git log --oneline -6\n  git tag --list\n' >&2
        if [[ "$MODE" == "push" ]]; then
            printf '[graduate] If a push already started, compare local and remote refs before retrying.\n' >&2
        fi
    fi
    cleanup
    exit "$status"
}
trap on_exit EXIT

while (($# > 0)); do
    case "$1" in
        --push)
            [[ "$MODE" == "dry-run" ]] || die "use only one of --prepare-only and --push"
            MODE="push"
            ;;
        --prepare-only)
            [[ "$MODE" == "dry-run" ]] || die "use only one of --prepare-only and --push"
            MODE="prepare-only"
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        --)
            shift
            break
            ;;
        -*)
            usage >&2
            die "unknown option: $1"
            ;;
        *)
            [[ -z "$TARGET" ]] || die "only one version may be supplied"
            TARGET="$1"
            ;;
    esac
    shift
done

if (($# > 0)); then
    [[ -z "$TARGET" && $# -eq 1 ]] || die "only one version may be supplied"
    TARGET="$1"
fi

if [[ -z "$TARGET" ]]; then
    usage >&2
    die "missing required version (for example vX.Y.Z or vX.Y.Z-rcN)"
fi

VERSION="${TARGET#v}"

stage "Validate target"
[[ -f "$CHECK_VERSION" ]] || die "missing $CHECK_VERSION"
python3 "$CHECK_VERSION" "$TARGET" --tag-only >/dev/null \
    || die "invalid target '$TARGET'; use vX.Y.Z or vX.Y.Z-rcN"
info "target tag: $TARGET"
info "target version: $VERSION"
info "mode: $MODE"

stage "Check repository root and branch"
actual_root="$(git rev-parse --show-toplevel 2>/dev/null)" \
    || die "not inside a Git checkout"
[[ "$actual_root" == "$REPO_ROOT" ]] \
    || die "root guard mismatch: Git root '$actual_root' is not script root '$REPO_ROOT'"
if [[ -n "${ASTCC_EXPECTED_REPO_ROOT:-}" ]]; then
    expected_root="$(cd "$ASTCC_EXPECTED_REPO_ROOT" && pwd)" \
        || die "ASTCC_EXPECTED_REPO_ROOT does not exist: $ASTCC_EXPECTED_REPO_ROOT"
    [[ "$actual_root" == "$expected_root" ]] \
        || die "root guard mismatch: expected '$expected_root', got '$actual_root'"
fi
[[ -f "$PLUGIN_FILE" ]] || die "missing plugin file: $PLUGIN_FILE"
[[ -f "$README_FILE" ]] || die "missing README: $README_FILE"

branch="$(git branch --show-current)"
[[ "$branch" == "$EXPECTED_BRANCH" ]] \
    || die "must start on $EXPECTED_BRANCH; current branch is '${branch:-detached HEAD}'"

dirty="$(git status --porcelain --untracked-files=normal)"
[[ -z "$dirty" ]] \
    || die "worktree is dirty; commit or remove pending changes first:
$dirty"

stage "Check dependencies"
for command in git just ddev python3 php node npm npx rsync zip unzip timeout; do
    command -v "$command" >/dev/null 2>&1 || die "missing dependency: $command"
done
for path in \
    "src/composer.phar" \
    "tests/vendor/bin/phpunit" \
    "tests/fixtures/require-staging.php" \
    "$CHECK_VERSION" \
    "$VERIFY_ARCHIVE" \
    "$ACTIVATION_SMOKE" \
    "playwright/.env" \
    "playwright.config.ts" \
    "node_modules" \
    "package.json"; do
    [[ -e "$path" ]] || die "missing dependency: $path"
done
[[ -d "$STAGING_PROJECT/.ddev" ]] \
    || die "staging project not found at $STAGING_PROJECT (set ASTCC_STAGING_PROJECT)"
[[ -f "$STAGING_PROJECT/public_html/wp-load.php" ]] \
    || die "staging WordPress root not found: $STAGING_PROJECT/public_html"
if [[ -L "$STAGING_PLUGIN" ]]; then
    die "staging plugin is a symlink: $STAGING_PLUGIN; the sync step requires a copied plugin directory"
fi

stage "Check ddev staging is already running"
ddev_json="$(cd "$STAGING_PROJECT" && timeout 60s ddev describe -j 2>/dev/null)" \
    || die "cannot query ddev in $STAGING_PROJECT; start it with: just up"
printf '%s' "$ddev_json" | python3 -c '
import json
import sys

try:
    data = json.load(sys.stdin)
except json.JSONDecodeError as error:
    print(f"[graduate] error: ddev returned invalid status: {error}", file=sys.stderr)
    raise SystemExit(1)

raw = data.get("raw", {})
status = raw.get("status")
if status != "running":
    print(
        f"[graduate] error: ddev status is {status!r}; start it with: just up",
        file=sys.stderr,
    )
    raise SystemExit(1)

php_version = str(raw.get("php_version", ""))
if php_version != "8.3" and not php_version.startswith("8.3."):
    print(
        f"[graduate] error: ddev PHP is {php_version!r}; production requires 8.3.x",
        file=sys.stderr,
    )
    raise SystemExit(1)

services = raw.get("services", {})
for name in ("web", "db", "memcached"):
    service = services.get(name)
    if service is not None and service.get("status") != "running":
        print(
            f"[graduate] error: ddev required service {name} is "
            f"{service.get('status')!r}; start it with: just up",
            file=sys.stderr,
        )
        raise SystemExit(1)
for name, service in services.items():
    service_status = service.get("status")
    if service_status in {"starting", "restarting", "rebuilding", "unhealthy"}:
        print(
            f"[graduate] error: ddev service {name} is {service_status!r}; "
            "wait for the rebuild/restart to finish",
            file=sys.stderr,
        )
        raise SystemExit(1)
' || die "ddev staging is not ready; start it with: just up and wait for healthy"

stage "Check target tag is unused"
if git rev-parse -q --verify "refs/tags/$TARGET" >/dev/null; then
    die "target tag already exists locally: $TARGET"
fi
remote_tag="$(GIT_TERMINAL_PROMPT=0 git ls-remote --tags "$REMOTE" "refs/tags/$TARGET" 2>&1)" \
    || die "cannot query remote '$REMOTE' for tag $TARGET; check the network and HTTPS auth, then retry"
[[ -z "$remote_tag" ]] \
    || die "target tag already exists on $REMOTE: $TARGET"
info "tag $TARGET is unused locally and on $REMOTE"

stage "Check dev and main match their remote refs"
remote_heads="$(GIT_TERMINAL_PROMPT=0 git ls-remote --heads "$REMOTE" refs/heads/main refs/heads/dev 2>&1)" \
    || die "cannot query remote '$REMOTE' branches; check the network and HTTPS auth"
remote_main="$(printf '%s\n' "$remote_heads" | awk '$2 == "refs/heads/main" {print $1}')"
remote_dev="$(printf '%s\n' "$remote_heads" | awk '$2 == "refs/heads/dev" {print $1}')"
[[ -n "$remote_main" && -n "$remote_dev" ]] \
    || die "remote '$REMOTE' must have both main and dev branches"
[[ "$(git rev-parse main)" == "$remote_main" ]] \
    || die "local main differs from $REMOTE/main; reconcile first with 'git fetch $REMOTE' (no reset here)"
[[ "$(git rev-parse dev)" == "$remote_dev" ]] \
    || die "local dev differs from $REMOTE/dev; push or reconcile dev first (no reset here)"
info "local main and dev match $REMOTE"

plan() {
    cat <<EOF
[graduate] Planned local steps:
  1. git checkout main
  2. git merge --no-ff dev
  3. Set Version:, COURSE_CUSTOMIZER_VERSION, and the top README changelog heading to $VERSION
  4. Commit the release bump with message: chore(release): prepare $TARGET
  5. python3 $CHECK_VERSION $TARGET
  6. just test
  7. just test-known-bugs
  8. python3 scripts/tickets.py roadmap --validate
  9. just sync
 10. Verify ddev PHP 8.3, then run just test-integration and just test-e2e with
     ASTCC_ALLOW_DESTRUCTIVE_TESTS=1, WP_ENVIRONMENT_TYPE=staging,
     ASTCC_TEST_ALLOWED_HOSTS=$STAGING_HOSTS, and fixture users $FIXTURE_USERS
 11. Build $PLUGIN_SLUG.zip with rsync excluding only root /vendor, run
     $VERIFY_ARCHIVE, then run $ACTIVATION_SMOKE against staging
 12. Create annotated tag $TARGET only after all checks pass
[graduate] Planned remote steps (only with --push):
 13. git push $REMOTE main
 14. git push $REMOTE $TARGET
 15. git checkout dev && git merge --ff-only main && git push $REMOTE dev
EOF
}

if [[ "$MODE" == "dry-run" ]]; then
    plan
    info "dry run complete: no branch, file, tag, or remote write was performed"
    info "use --prepare-only for local preparation, or --push to publish (user opt-in)"
    exit 0
fi

stage "Merge dev into main"
[[ ! -e "$(git rev-parse --git-path MERGE_HEAD)" ]] \
    || die "a merge is already in progress; resolve or abort it first"
run git checkout main
run git merge --no-ff dev -m "Merge branch 'dev' into main for $TARGET"

stage "Bump release version"
python3 - "$PLUGIN_FILE" "$README_FILE" "$VERSION" <<'PY'
from __future__ import annotations

import re
import sys
from pathlib import Path

plugin_path = Path(sys.argv[1])
readme_path = Path(sys.argv[2])
version = sys.argv[3]

plugin = plugin_path.read_text(encoding="utf-8")
plugin, header_count = re.subn(
    r"(?m)^([ \t/*#@]*Version:[ \t]*)\S+[ \t]*$",
    lambda match: match.group(1) + version,
    plugin,
    count=1,
)
if header_count != 1:
    raise SystemExit(f"could not find the plugin Version header in {plugin_path}")

plugin, constant_count = re.subn(
    r"""(define\s*\(\s*["']COURSE_CUSTOMIZER_VERSION["']\s*,\s*["'])[^"']+(["']\s*\))""",
    lambda match: match.group(1) + version + match.group(2),
    plugin,
    count=1,
)
if constant_count != 1:
    raise SystemExit(f"could not find COURSE_CUSTOMIZER_VERSION in {plugin_path}")

readme = readme_path.read_text(encoding="utf-8")
changelog = re.search(r"^##\s+Changelog\s*$", readme, re.MULTILINE)
if changelog is None:
    raise SystemExit(f"could not find the README Changelog section in {readme_path}")

remainder = readme[changelog.end():]
first_section = re.search(r"^###\s+(\S+)\s*$", remainder, re.MULTILINE)
if first_section is not None and first_section.group(1) == version:
    pass
else:
    if re.search(r"-rc[0-9]+$", version):
        entry = (
            f"### {version}\n\n"
            f"- Release candidate {version} for the {version.split('-rc', 1)[0]} release.\n\n"
        )
    else:
        entry = f"### {version}\n\n- Release {version}.\n\n"
    insertion = changelog.end() + (first_section.start() if first_section else len(remainder))
    prefix = readme[:insertion]
    if not prefix.endswith("\n\n"):
        entry = ("\n" if prefix.endswith("\n") else "\n\n") + entry
    readme = prefix + entry + readme[insertion:]

plugin_path.write_text(plugin, encoding="utf-8")
readme_path.write_text(readme, encoding="utf-8")
print(f"[graduate] bumped {plugin_path} and {readme_path} to {version}")
PY

stage "Verify tag and source versions"
run python3 "$CHECK_VERSION" "$TARGET"

stage "Commit the release bump"
run git diff --check
run git add -- "$PLUGIN_FILE" "$README_FILE"
run git commit -m "chore(release): prepare $TARGET"

stage "Run host checks"
run just test
run just test-known-bugs
run python3 scripts/tickets.py roadmap --validate

stage "Sync staging to the bumped checkout"
run just sync

stage "Run PHP 8.3 integration and full browser suites"
( cd "$STAGING_PROJECT" && ddev exec php -r \
    'exit(PHP_VERSION_ID >= 80300 && PHP_VERSION_ID < 80400 ? 0 : 1);' ) \
    || die "ddev PHP is not 8.3.x"
export ASTCC_ALLOW_DESTRUCTIVE_TESTS=1
export WP_ENVIRONMENT_TYPE=staging
export ASTCC_TEST_ALLOWED_HOSTS="$STAGING_HOSTS"
export ASTCC_EXPECTED_WP_ROOT="$STAGING_WP_ROOT"
export E2E_FIXTURE_USERS="$FIXTURE_USERS"
run just test-integration
run just test-e2e

stage "Build and verify the release archive"
BUILD_ROOT="$(mktemp -d "$REPO_ROOT/.release-build.XXXXXX")"
RELEASE_DIR="$BUILD_ROOT/$PLUGIN_SLUG"
ZIP="$BUILD_ROOT/$PLUGIN_SLUG.zip"
mkdir -p "$RELEASE_DIR"
run rsync -a --exclude='/vendor/' "$REPO_ROOT/src/" "$RELEASE_DIR/"
run cp "$REPO_ROOT/README.md" "$REPO_ROOT/LICENSE" "$RELEASE_DIR/"
run_in_staging ddev exec php "$REPO_ROOT/src/composer.phar" install \
    --working-dir="$RELEASE_DIR" --no-dev --optimize-autoloader
run cp "$REPO_ROOT/.distignore" "$BUILD_ROOT/.distignore"
( cd "$BUILD_ROOT" && zip -qr "$ZIP" "$PLUGIN_SLUG" -x@.distignore )
run_in_staging ddev exec bash "$REPO_ROOT/$VERIFY_ARCHIVE" "$ZIP" "$PLUGIN_SLUG"

stage "Run staging activation smoke"
( cd "$STAGING_PROJECT" && \
    ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 \
    WP_ENVIRONMENT_TYPE=staging \
    WP_ROOT="$STAGING_WP_ROOT" \
    ASTCC_EXPECTED_WP_ROOT="$STAGING_WP_ROOT" \
    ASTCC_TEST_ALLOWED_HOSTS="$STAGING_HOSTS" \
    bash "$REPO_ROOT/$ACTIVATION_SMOKE" "$ZIP" "$PLUGIN_SLUG" ) \
    || die "activation smoke failed; the original plugin must be restored before retrying"

stage "Create annotated tag"
run git tag -a "$TARGET" -m "Release $TARGET"

if [[ "$MODE" == "prepare-only" ]]; then
    info "prepared locally: main, the release commit, and tag $TARGET exist in this checkout"
    info "no remote write was performed"
    info "publishing later must be done manually by the user, not by an agent"
    exit 0
fi

stage "Push main and tag"
run git push "$REMOTE" main
run git push "$REMOTE" "$TARGET"

stage "Fast-forward dev and push"
run git checkout dev
run git merge --ff-only main
run git push "$REMOTE" dev

info "published $TARGET: main, tag, and dev were pushed to $REMOTE"
info "no publication API was called; production deployment was not performed"
