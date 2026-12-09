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
