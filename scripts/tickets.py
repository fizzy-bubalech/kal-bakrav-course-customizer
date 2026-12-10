#!/usr/bin/env python3
"""Local Markdown ticket CLI for course-customizer.

No network, no tokens, no database. Ticket files are the source of truth.

Usage examples:
    python3 scripts/tickets.py list
    python3 scripts/tickets.py list --status open --priority p0
    python3 scripts/tickets.py list --type security --json
    python3 scripts/tickets.py show ASTCC-SEC-001
    python3 scripts/tickets.py start ASTCC-SEC-001
    python3 scripts/tickets.py done ASTCC-SEC-001
    python3 scripts/tickets.py set ASTCC-SEC-001 priority p0
    python3 scripts/tickets.py new "Fix the thing" --type bug --priority p2
    python3 scripts/tickets.py index
"""

from __future__ import annotations

import argparse
import datetime as dt
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent / "docs" / "tickets"
PRIORITY_ORDER = {"p0": 0, "p1": 1, "p2": 2, "p3": 3, "": 99}
STATUSES = {"open", "in-progress", "blocked", "needs-info", "done", "wontfix"}
FIELDS = {"title", "status", "priority", "type", "area", "milestone"}
TYPE_TOPICS = {
    "security": "security",
    "bug": "bugs",
    "perf": "performance",
    "refactor": "architecture",
    "chore": "tooling",
}
TYPE_MILESTONES = {
    "security": "security-hardening",
    "bug": "correctness",
    "perf": "performance",
    "refactor": "refactor",
    "chore": "tooling",
}
TYPE_PREFIXES = {
    "security": "SEC",
    "bug": "BUG",
    "perf": "PERF",
    "refactor": "ARCH",
    "chore": "TOOL",
}
FRONTMATTER_RE = re.compile(r"^---\n(.*?)\n---\n(.*)$", re.S)
ROADMAP_SCHEMA_VERSION = 2
ROADMAP_FILENAME = "roadmap.json"
TERMINAL_STATUSES = {"done", "wontfix"}
ELIGIBLE_STATUSES = {"open", "in-progress"}
RELEASE_CANDIDATE = "candidate"
RELEASE_NEXT = "next"
RELEASE_MEMBERSHIPS = {RELEASE_CANDIDATE, RELEASE_NEXT}
# Only one release can be the live production candidate at a time.
CURRENT_RELEASES = {RELEASE_CANDIDATE}


class RoadmapError(Exception):
    """Invalid roadmap configuration or ineligible request."""


class Ticket:
    def __init__(self, path: Path, meta: dict[str, str], body: str):
        self.path = path
        self.meta = meta
        self.body = body

    @property
    def id(self) -> str:
        return self.meta.get("id", self.path.stem)

    def as_dict(self) -> dict:
        return {
            "id": self.id,
            "title": self.meta.get("title", ""),
            "status": self.meta.get("status", ""),
            "priority": self.meta.get("priority", ""),
            "type": self.meta.get("type", ""),
            "area": self.meta.get("area", ""),
            "milestone": self.meta.get("milestone", ""),
            "path": str(self.path.relative_to(Path.cwd())) if self.path.is_relative_to(Path.cwd()) else str(self.path),
        }


def _unquote(value: str) -> str:
    value = value.strip()
    if len(value) >= 2 and value[0] == '"' and value[-1] == '"':
        try:
            return json.loads(value)
        except json.JSONDecodeError:
            return value[1:-1]
    return value


def _quote(value: str) -> str:
    return json.dumps(str(value), ensure_ascii=False)


def load_ticket(path: Path) -> Ticket:
    text = path.read_text(encoding="utf-8")
    match = FRONTMATTER_RE.match(text)
    if not match:
        raise ValueError(f"missing YAML frontmatter: {path}")
    meta: dict[str, str] = {}
    for line in match.group(1).splitlines():
        if not line.strip() or line.lstrip().startswith("#"):
            continue
        if ":" not in line:
            continue
        key, value = line.split(":", 1)
        meta[key.strip()] = _unquote(value)
    return Ticket(path, meta, match.group(2))


def iter_tickets(root: Path):
    for path in sorted(root.glob("*/*.md")):
        if path.name in {"README.md", "INDEX.md"}:
            continue
        try:
            yield load_ticket(path)
        except ValueError as exc:
            print(f"warning: {exc}", file=sys.stderr)


def find_ticket(root: Path, ticket_id: str) -> Ticket:
    wanted = ticket_id.upper()
    for ticket in iter_tickets(root):
        if ticket.id.upper() == wanted:
            return ticket
    raise SystemExit(f"error: ticket not found: {ticket_id}")


def sorted_tickets(tickets: list[Ticket]) -> list[Ticket]:
    return sorted(
        tickets,
        key=lambda t: (
            PRIORITY_ORDER.get(t.meta.get("priority", ""), 99),
            t.id,
        ),
    )


def print_table(tickets: list[Ticket]):
    if not tickets:
        print("no tickets")
        return
    rows = [
        [
            t.id,
            t.meta.get("priority", ""),
            t.meta.get("type", ""),
            t.meta.get("area", ""),
            t.meta.get("status", ""),
            t.meta.get("title", ""),
        ]
        for t in sorted_tickets(tickets)
    ]
    headers = ["ID", "P", "TYPE", "AREA", "STATUS", "TITLE"]
    widths = [max(len(str(row[i])) for row in [headers, *rows]) for i in range(len(headers))]
    fmt = "  ".join(f"{{:{w}}}" for w in widths)
    print(fmt.format(*headers))
    print(fmt.format(*["-" * w for w in widths]))
    for row in rows:
        print(fmt.format(*row))
    print(f"\n{len(rows)} ticket(s)")


def cmd_list(args, root: Path):
    tickets = list(iter_tickets(root))
    for field, expected in [
        ("status", args.status),
        ("priority", args.priority),
        ("type", args.type),
        ("area", args.area),
        ("milestone", args.milestone),
    ]:
        if expected:
            tickets = [t for t in tickets if t.meta.get(field) == expected]
    if args.search:
        needle = args.search.lower()
        tickets = [
            t
            for t in tickets
            if needle in t.id.lower()
            or needle in t.meta.get("title", "").lower()
            or needle in t.body.lower()
        ]
    if args.json:
        print(json.dumps([t.as_dict() for t in sorted_tickets(tickets)], indent=2, ensure_ascii=False))
    else:
        print_table(tickets)


def cmd_show(args, root: Path):
    ticket = find_ticket(root, args.id)
    if args.json:
        print(json.dumps({**ticket.as_dict(), "body": ticket.body}, indent=2, ensure_ascii=False))
    else:
        print(ticket.path.read_text(encoding="utf-8"), end="")


def rewrite_meta(ticket: Ticket, updates: dict[str, str]):
    text = ticket.path.read_text(encoding="utf-8")
    match = FRONTMATTER_RE.match(text)
    if not match:
        raise SystemExit(f"error: missing frontmatter: {ticket.path}")
    lines = match.group(1).splitlines()
    seen = set()
    new_lines = []
    for line in lines:
        if ":" in line and not line.lstrip().startswith("#"):
            key = line.split(":", 1)[0].strip()
            if key in updates:
                new_lines.append(f"{key}: {_quote(updates[key])}")
                seen.add(key)
                continue
        new_lines.append(line)
    for key, value in updates.items():
        if key not in seen:
            new_lines.append(f"{key}: {_quote(value)}")
    if "updated" in updates and "updated" not in seen:
        pass
    text = "---\n" + "\n".join(new_lines) + "\n---\n" + match.group(2)
    ticket.path.write_text(text, encoding="utf-8")
    print(f"updated {ticket.id}: {', '.join(f'{k}={v}' for k, v in updates.items())}")


def cmd_set(args, root: Path):
    ticket = find_ticket(root, args.id)
    if args.field not in FIELDS:
        raise SystemExit(f"error: field must be one of: {', '.join(sorted(FIELDS))}")
    value = args.value
    if args.field == "status" and value not in STATUSES:
        raise SystemExit(f"error: status must be one of: {', '.join(sorted(STATUSES))}")
    updates = {args.field: value, "updated": dt.date.today().isoformat()}
    rewrite_meta(ticket, updates)


def cmd_status(args, root: Path, status: str):
    ticket = find_ticket(root, args.id)
    rewrite_meta(ticket, {"status": status, "updated": dt.date.today().isoformat()})


def cmd_path(args, root: Path):
    ticket = find_ticket(root, args.id)
    print(ticket.path)


def cmd_stats(args, root: Path):
    tickets = list(iter_tickets(root))
    print(f"total: {len(tickets)}")
    for field in ("status", "priority", "type", "area", "milestone"):
        counts: dict[str, int] = {}
        for ticket in tickets:
            key = ticket.meta.get(field, "") or "(none)"
            counts[key] = counts.get(key, 0) + 1
        print(f"\n{field}:")
        for key in sorted(counts):
            print(f"  {key}: {counts[key]}")


def cmd_index(args, root: Path):
    tickets = sorted_tickets(list(iter_tickets(root)))
    lines = [
        "# Ticket Index",
        "",
        "Generated by `python3 scripts/tickets.py index`. Do not edit by hand.",
        "",
        f"Total: {len(tickets)}",
        "",
    ]
    by_milestone: dict[str, list[Ticket]] = {}
    for ticket in tickets:
        by_milestone.setdefault(ticket.meta.get("milestone", "") or "(none)", []).append(ticket)
    for milestone in sorted(by_milestone):
        lines += [f"## {milestone}", "", "| ID | P | Type | Area | Status | Title |", "|---|---|---|---|---|---|"]
        for t in by_milestone[milestone]:
            rel = t.path.relative_to(root).as_posix()
            lines.append(
                f"| [{t.id}]({rel}) | {t.meta.get('priority','')} | {t.meta.get('type','')} | "
                f"{t.meta.get('area','')} | {t.meta.get('status','')} | {t.meta.get('title','')} |"
            )
        lines.append("")
    (root / "INDEX.md").write_text("\n".join(lines), encoding="utf-8")
    print(f"wrote {root / 'INDEX.md'} ({len(tickets)} tickets)")


def cmd_new(args, root: Path):
    typ = args.type
    topic = TYPE_TOPICS.get(typ, "misc")
    directory = root / topic
    directory.mkdir(parents=True, exist_ok=True)
    prefix = f"ASTCC-{TYPE_PREFIXES.get(typ, typ.upper())}-"
    numbers = []
    for path in directory.glob("*.md"):
        match = re.search(r"-(\d{3})$", path.stem)
        if match:
            numbers.append(int(match.group(1)))
    next_number = max(numbers, default=0) + 1
    ticket_id = f"{prefix}{next_number:03d}"
    while (directory / f"{ticket_id}.md").exists():
        next_number += 1
        ticket_id = f"{prefix}{next_number:03d}"
    today = dt.date.today().isoformat()
    meta = {
        "id": ticket_id,
        "title": args.title,
        "status": "open",
        "priority": args.priority,
        "type": typ,
        "area": args.area,
        "milestone": args.milestone or TYPE_MILESTONES.get(typ, "correctness"),
        "created": today,
        "updated": today,
    }
    body = "\n".join(
        [
            "## Summary",
            "",
            args.title,
            "",
            "## Evidence",
            "",
            "- ",
            "",
            "## Acceptance criteria",
            "",
            "- ",
            "",
            "## Work log",
            "",
            "<!-- Add dated notes here. -->",
            "",
        ]
    )
    frontmatter = "\n".join(f"{key}: {_quote(value)}" for key, value in meta.items())
    path = directory / f"{ticket_id}.md"
    path.write_text(f"---\n{frontmatter}\n---\n{body}", encoding="utf-8")
    print(path)


def _ticket_map(root: Path) -> dict[str, Ticket]:
    return {ticket.id: ticket for ticket in iter_tickets(root)}


def load_roadmap(root: Path, tickets: dict[str, Ticket] | None = None) -> dict:
    """Load and validate docs/tickets/roadmap.json.

    Validation is intentionally strict: unknown IDs, duplicates, active tickets
    missing from the order, dependencies outside the order, and cycles all fail.
    """
    tickets = tickets if tickets is not None else _ticket_map(root)
    path = root / ROADMAP_FILENAME
    if not path.exists():
        raise RoadmapError(f"missing roadmap config: {path}")
    try:
        raw = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError) as exc:
        raise RoadmapError(f"cannot read roadmap config {path}: {exc}") from exc
    if not isinstance(raw, dict):
        raise RoadmapError(f"roadmap config must be a JSON object: {path}")
    schema_version = raw.get("schema_version")
    if schema_version != ROADMAP_SCHEMA_VERSION:
        raise RoadmapError(
            f"roadmap schema_version must be {ROADMAP_SCHEMA_VERSION}, got {schema_version!r}"
        )
    current_release = raw.get("current_release")
    if not isinstance(current_release, str) or current_release.strip() not in CURRENT_RELEASES:
        raise RoadmapError(
            f"roadmap current_release must be one of: {', '.join(sorted(CURRENT_RELEASES))}; "
            f"got {current_release!r}"
        )
    current_release = current_release.strip()
    order = raw.get("order")
    if not isinstance(order, list):
        raise RoadmapError("roadmap order must be an array")

    entries: list[dict] = []
    positions: dict[str, int] = {}
    next_release_started_at: int | None = None
    for position, entry in enumerate(order, 1):
        if not isinstance(entry, dict):
            raise RoadmapError(f"roadmap order entry {position} must be an object")
        ticket_id = entry.get("id")
        if not isinstance(ticket_id, str) or not ticket_id.strip():
            raise RoadmapError(f"roadmap order entry {position} has no valid id")
        ticket_id = ticket_id.strip()
        if ticket_id in positions:
            raise RoadmapError(
                f"duplicate ticket in roadmap order: {ticket_id} "
                f"(positions {positions[ticket_id]} and {position})"
            )
        release = entry.get("release")
        if not isinstance(release, str) or release.strip() not in RELEASE_MEMBERSHIPS:
            raise RoadmapError(
                f"roadmap release for {ticket_id} must be one of: "
                f"{', '.join(sorted(RELEASE_MEMBERSHIPS))}; got {release!r}"
            )
        release = release.strip()
        if release == RELEASE_NEXT:
            if next_release_started_at is None:
                next_release_started_at = position
        elif next_release_started_at is not None:
            raise RoadmapError(
                f"candidate ticket {ticket_id} appears after the next-release boundary "
                f"at position {next_release_started_at}"
            )
        depends_on = entry.get("depends_on", [])
        if depends_on is None:
            depends_on = []
        if not isinstance(depends_on, list) or any(
            not isinstance(dep, str) or not dep.strip() for dep in depends_on
        ):
            raise RoadmapError(f"roadmap depends_on for {ticket_id} must be an array of ticket IDs")
        positions[ticket_id] = position
        entries.append(
            {
                "id": ticket_id,
                "release": release,
                "depends_on": [dep.strip() for dep in depends_on],
            }
        )

    unknown = [entry["id"] for entry in entries if entry["id"] not in tickets]
    if unknown:
        raise RoadmapError(f"roadmap references unknown ticket ID(s): {', '.join(unknown)}")

    if not any(entry["release"] == RELEASE_CANDIDATE for entry in entries):
        raise RoadmapError("roadmap must contain at least one candidate ticket")

    missing_active = sorted(
        ticket.id
        for ticket in tickets.values()
        if ticket.meta.get("status") not in TERMINAL_STATUSES and ticket.id not in positions
    )
    if missing_active:
        raise RoadmapError(f"active ticket(s) missing from roadmap: {', '.join(missing_active)}")

    dependencies = {entry["id"]: entry["depends_on"] for entry in entries}
    referenced = {dep for deps in dependencies.values() for dep in deps}
    unknown_deps = sorted(dep for dep in referenced if dep not in tickets)
    if unknown_deps:
        raise RoadmapError(f"roadmap references unknown dependency ID(s): {', '.join(unknown_deps)}")
    unordered_deps = sorted(dep for dep in referenced if dep not in positions)
    if unordered_deps:
        raise RoadmapError(
            f"dependency not present in roadmap order: {', '.join(unordered_deps)}"
        )

    state: dict[str, int] = {}
    stack: list[str] = []

    def visit(ticket_id: str) -> None:
        if state.get(ticket_id) == 2:
            return
        if state.get(ticket_id) == 1:
            cycle_start = stack.index(ticket_id)
            cycle = stack[cycle_start:] + [ticket_id]
            raise RoadmapError(f"dependency cycle: {' -> '.join(cycle)}")
        state[ticket_id] = 1
        stack.append(ticket_id)
        for dependency in dependencies[ticket_id]:
            visit(dependency)
        stack.pop()
        state[ticket_id] = 2

    for entry in entries:
        visit(entry["id"])

    return {
        "schema_version": schema_version,
        "current_release": current_release,
        "order": entries,
    }


def build_roadmap(root: Path) -> tuple[dict, list[dict]]:
    """Return the validated config and ordered roadmap rows."""
    tickets = _ticket_map(root)
    config = load_roadmap(root, tickets)
    rows: list[dict] = []
    next_ticket_id: str | None = None
    for position, entry in enumerate(config["order"], 1):
        ticket = tickets[entry["id"]]
        release = entry["release"]
        status = ticket.meta.get("status", "")
        unsatisfied = [
            dependency
            for dependency in entry["depends_on"]
            if tickets[dependency].meta.get("status") not in TERMINAL_STATUSES
        ]
        if release == RELEASE_NEXT:
            eligible = False
            eligibility = status if status in TERMINAL_STATUSES else "next-release"
        else:
            eligible = status in ELIGIBLE_STATUSES and not unsatisfied
            if status in TERMINAL_STATUSES:
                eligibility = status
            elif status == "blocked":
                eligibility = "blocked"
            elif status == "needs-info":
                eligibility = "needs-info"
            elif status not in ELIGIBLE_STATUSES:
                eligibility = f"status:{status or 'unknown'}"
            elif unsatisfied:
                details = ", ".join(
                    f"{dependency} ({tickets[dependency].meta.get('status', 'unknown')})"
                    for dependency in unsatisfied
                )
                eligibility = f"deps-unmet: {details}"
            elif next_ticket_id is None:
                eligibility = "next"
                next_ticket_id = ticket.id
            else:
                eligibility = "ready"
        row = {
            **ticket.as_dict(),
            "release": release,
            "production_candidate": release == RELEASE_CANDIDATE,
            "order": position,
            "depends_on": entry["depends_on"],
            "unsatisfied_dependencies": unsatisfied,
            "eligible": eligible,
            "eligibility": eligibility,
        }
        rows.append(row)
    candidate_rows = [row for row in rows if row["release"] == RELEASE_CANDIDATE]
    config["production_candidate_ready"] = bool(candidate_rows) and all(
        row["status"] in TERMINAL_STATUSES for row in candidate_rows
    )
    return config, rows


def _candidate_rows(rows: list[dict]) -> list[dict]:
    return [row for row in rows if row["release"] == RELEASE_CANDIDATE]


def _next_release_rows(rows: list[dict]) -> list[dict]:
    return [row for row in rows if row["release"] == RELEASE_NEXT]


def print_roadmap_section(title: str, rows: list[dict]) -> None:
    print(f"\n{title}")
    if not rows:
        print("  (none)")
        return
    headers = ["ORDER", "ELIGIBILITY", "STATUS", "P", "ID", "TITLE"]
    table = [
        [
            str(row["order"]),
            row["eligibility"],
            row["status"],
            row["priority"],
            row["id"],
            row["title"],
        ]
        for row in rows
    ]
    widths = [max(len(str(row[i])) for row in [headers, *table]) for i in range(len(headers))]
    fmt = "  ".join(f"{{:{w}}}" for w in widths)
    print(fmt.format(*headers))
    print(fmt.format(*["-" * width for width in widths]))
    for row in table:
        print(fmt.format(*row))


def cmd_roadmap(args, root: Path):
    try:
        config, rows = build_roadmap(root)
    except RoadmapError as exc:
        raise SystemExit(f"error: {exc}") from exc
    candidate_rows = _candidate_rows(rows)
    next_release_rows = _next_release_rows(rows)
    if args.validate:
        if args.json:
            print(
                json.dumps(
                    {
                        "ok": True,
                        "schema_version": config["schema_version"],
                        "current_release": config["current_release"],
                        "production_candidate_ready": config["production_candidate_ready"],
                        "candidate_tickets": len(candidate_rows),
                        "next_release_tickets": len(next_release_rows),
                    }
                )
            )
        else:
            print(
                f"roadmap OK: {len(rows)} ticket(s), schema_version={config['schema_version']}, "
                f"current_release={config['current_release']}, "
                f"candidate={len(candidate_rows)}, next={len(next_release_rows)}"
            )
        return
    next_ticket = next((row for row in candidate_rows if row["eligibility"] == "next"), None)
    if args.json:
        print(
            json.dumps(
                {
                    "schema_version": config["schema_version"],
                    "current_release": config["current_release"],
                    "production_candidate_ready": config["production_candidate_ready"],
                    "next": next_ticket["id"] if next_ticket else None,
                    "candidate_tickets": candidate_rows,
                    "next_release_tickets": next_release_rows,
                    "tickets": rows,
                },
                indent=2,
                ensure_ascii=False,
            )
        )
        return
    print_roadmap_section("PRODUCTION RELEASE CANDIDATE (current_release)", candidate_rows)
    print_roadmap_section("NEXT RELEASE (locked until candidate ships)", next_release_rows)
    if config["production_candidate_ready"]:
        print("\nproduction candidate ready: all candidate tickets are done or wontfix")
        print("next: none — ship the production candidate before starting next-release work")
    else:
        print(f"\nnext: {next_ticket['id'] if next_ticket else 'none eligible'}")


def cmd_next(args, root: Path):
    try:
        config, rows = build_roadmap(root)
    except RoadmapError as exc:
        raise SystemExit(f"error: {exc}") from exc
    candidate_rows = _candidate_rows(rows)
    next_release_rows = _next_release_rows(rows)
    row = next((item for item in candidate_rows if item["eligibility"] == "next"), None)
    if row is None:
        if config["production_candidate_ready"]:
            if args.json:
                print(
                    json.dumps(
                        {
                            "schema_version": config["schema_version"],
                            "current_release": config["current_release"],
                            "status": "production-candidate-ready",
                            "ticket": None,
                            "next_release": [
                                {
                                    "id": item["id"],
                                    "status": item["status"],
                                    "eligibility": item["eligibility"],
                                }
                                for item in next_release_rows
                            ],
                        },
                        indent=2,
                        ensure_ascii=False,
                    )
                )
            else:
                print("production release candidate ready")
                print("All candidate tickets are done or wontfix.")
                print("No next-release ticket selected. Ship the candidate, then advance current_release.")
            return
        raise SystemExit("error: no eligible candidate ticket in roadmap")
    start_command = f"python3 scripts/tickets.py start {row['id']}"
    show_command = f"python3 scripts/tickets.py show {row['id']}"
    if args.json:
        print(
            json.dumps(
                {
                    "schema_version": config["schema_version"],
                    "current_release": config["current_release"],
                    "status": "next-candidate-ticket",
                    "ticket": row,
                    "start": start_command,
                    "show": show_command,
                },
                indent=2,
                ensure_ascii=False,
            )
        )
        return
    print(row["id"])
    print("release: candidate (production release candidate)")
    print(f"priority: {row['priority']}")
    print(f"title: {row['title']}")
    print(f"path: {row['path']}")
    print(f"start: {start_command}")
    print(f"show: {show_command}")


def build_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(description="Local Markdown ticket CLI")
    parser.add_argument("--root", type=Path, default=ROOT, help=f"ticket root (default: {ROOT})")
    sub = parser.add_subparsers(dest="command", required=True)

    p = sub.add_parser("list", help="list tickets")
    p.add_argument("--status")
    p.add_argument("--priority")
    p.add_argument("--type")
    p.add_argument("--area")
    p.add_argument("--milestone")
    p.add_argument("--search")
    p.add_argument("--json", action="store_true")
    p.set_defaults(func=cmd_list)

    p = sub.add_parser("show", help="show one ticket")
    p.add_argument("id")
    p.add_argument("--json", action="store_true")
    p.set_defaults(func=cmd_show)

    p = sub.add_parser("set", help="set a frontmatter field")
    p.add_argument("id")
    p.add_argument("field")
    p.add_argument("value")
    p.set_defaults(func=cmd_set)

    for name, status in [("start", "in-progress"), ("done", "done"), ("block", "blocked"), ("reopen", "open")]:
        p = sub.add_parser(name, help=f"set status to {status}")
        p.add_argument("id")
        p.set_defaults(func=lambda args, root, status=status: cmd_status(args, root, status))

    p = sub.add_parser("path", help="print ticket file path")
    p.add_argument("id")
    p.set_defaults(func=cmd_path)

    p = sub.add_parser("stats", help="count tickets by field")
    p.set_defaults(func=cmd_stats)

    p = sub.add_parser("index", help="regenerate INDEX.md")
    p.set_defaults(func=cmd_index)

    p = sub.add_parser("roadmap", help="show the declarative ticket roadmap")
    p.add_argument("--json", action="store_true")
    p.add_argument("--validate", action="store_true", help="validate roadmap.json and exit")
    p.set_defaults(func=cmd_roadmap)

    p = sub.add_parser("next", help="show the first eligible ticket in roadmap order")
    p.add_argument("--json", action="store_true")
    p.set_defaults(func=cmd_next)

    p = sub.add_parser("new", help="create a new ticket")
    p.add_argument("title")
    p.add_argument("--type", default="bug", choices=sorted(TYPE_TOPICS))
    p.add_argument("--priority", default="p2", choices=["p0", "p1", "p2", "p3"])
    p.add_argument("--area", default="backend")
    p.add_argument("--milestone")
    p.set_defaults(func=cmd_new)

    return parser


def main() -> int:
    parser = build_parser()
    args = parser.parse_args()
    args.func(args, args.root)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
