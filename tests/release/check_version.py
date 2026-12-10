#!/usr/bin/env python3
"""Guard a release tag against the plugin source version.

The tag must be lowercase SemVer with a ``v`` prefix: ``vX.Y.Z`` for a stable
release or ``vX.Y.Z-rcN`` for release candidate ``N``. It must match all of these
version sources in the checkout:

* the ``Version:`` plugin header;
* the ``COURSE_CUSTOMIZER_VERSION`` constant;
* the topmost ``README.md`` changelog section.

The plugin header must also name the plugin ``Course Customizer``.

Usage: tests/release/check_version.py <tag> [--root PATH] [--tag-only]
"""

from __future__ import annotations

import argparse
import re
import sys
from pathlib import Path

PLUGIN_NAME = "Course Customizer"
PLUGIN_FILE = Path("src/course-customizer-php8.1.php")
README_FILE = Path("README.md")
TAG_PATTERN = re.compile(
    r"^v"
    r"(?P<major>0|[1-9]\d*)\."
    r"(?P<minor>0|[1-9]\d*)\."
    r"(?P<patch>0|[1-9]\d*)"
    r"(?:-rc(?P<rc>0|[1-9]\d*))?$"
)


class VersionGuardError(Exception):
    """A version source does not agree with the release tag."""


def read_text(path: Path) -> str:
    try:
        return path.read_text(encoding="utf-8")
    except OSError as error:
        raise VersionGuardError(f"cannot read {path}: {error.strerror}") from error


def tag_version(tag: str) -> str:
    match = TAG_PATTERN.fullmatch(tag)
    if match is None:
        raise VersionGuardError(
            f"tag {tag!r} is not lowercase exact SemVer; expected "
            "v<MAJOR.MINOR.PATCH> or v<MAJOR.MINOR.PATCH>-rc<N>"
        )
    base = ".".join(
        match.group(name) for name in ("major", "minor", "patch")
    )
    rc = match.group("rc")
    return f"{base}-rc{rc}" if rc is not None else base


def plugin_header_value(source: str, field: str) -> str | None:
    match = re.search(rf"^[ \t/*#@]*{re.escape(field)}:\s*(.+?)\s*$", source, re.MULTILINE)
    return match.group(1) if match else None


def plugin_versions(plugin_source: str) -> tuple[str | None, str | None]:
    name = plugin_header_value(plugin_source, "Plugin Name")
    version = plugin_header_value(plugin_source, "Version")
    return name, version


def constant_version(plugin_source: str) -> str | None:
    match = re.search(
        r"""define\s*\(\s*['"]COURSE_CUSTOMIZER_VERSION['"]\s*,\s*['"]([^'"]+)['"]\s*\)""",
        plugin_source,
    )
    return match.group(1) if match else None


def changelog_version(readme_source: str) -> str | None:
    changelog = re.search(r"^##\s+Changelog\s*$", readme_source, re.MULTILINE)
    if changelog is None:
        return None
    remainder = readme_source[changelog.end():]
    section = re.search(r"^###\s+(\S+)\s*$", remainder, re.MULTILINE)
    return section.group(1) if section else None


def check(root: Path, tag: str) -> str:
    expected = tag_version(tag)

    plugin_path = root / PLUGIN_FILE
    plugin_source = read_text(plugin_path)
    name, header_version = plugin_versions(plugin_source)
    constant = constant_version(plugin_source)

    readme_path = root / README_FILE
    changelog = changelog_version(read_text(readme_path))

    errors: list[str] = []
    if name != PLUGIN_NAME:
        errors.append(
            f"plugin header name is {name!r}; expected {PLUGIN_NAME!r} "
            f"({plugin_path})"
        )
    if header_version != expected:
        errors.append(
            f"plugin header Version is {header_version!r}; tag {tag} is {expected!r} "
            f"({plugin_path})"
        )
    if constant != expected:
        errors.append(
            f"COURSE_CUSTOMIZER_VERSION is {constant!r}; tag {tag} is {expected!r} "
            f"({plugin_path})"
        )
    if changelog != expected:
        errors.append(
            f"topmost README changelog section is {changelog!r}; "
            f"tag {tag} is {expected!r} ({readme_path})"
        )

    if errors:
        raise VersionGuardError("\n".join(errors))
    return expected


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(
        description="Check that a release tag matches the plugin source version."
    )
    parser.add_argument("tag", help="release tag, for example v0.4.0 or v0.4.1-rc1")
    parser.add_argument(
        "--root",
        type=Path,
        default=Path(__file__).resolve().parents[2],
        help="repository root to inspect (default: this checkout)",
    )
    parser.add_argument(
        "--tag-only",
        action="store_true",
        help="validate only the tag syntax, without reading the checkout",
    )
    args = parser.parse_args(argv)

    try:
        version = tag_version(args.tag)
        if args.tag_only:
            print(f"[release-version] tag {args.tag} is a valid release tag.")
            return 0
        check(args.root, args.tag)
    except VersionGuardError as error:
        for line in str(error).splitlines():
            print(f"[release-version] error: {line}", file=sys.stderr)
        return 1

    print(
        f"[release-version] tag {args.tag} matches plugin {version}, "
        f"header name {PLUGIN_NAME!r}, and README changelog."
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())
