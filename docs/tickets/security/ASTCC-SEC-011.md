---
id: "ASTCC-SEC-011"
title: "Upgrade vulnerable Composer dependencies"
status: "open"
priority: "p1"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

`composer audit --locked` reports nine advisories in the production lock file. Some affect
readers or integrations not used by this plugin, but the locked versions still require upgrade
and reachability review.

## Evidence

- `phpoffice/phpspreadsheet 5.7.0`: seven advisories.
- `symfony/cache v6.4.38`: one advisory.
- `symfony/expression-language v6.4.32`: one unbounded-nesting denial-of-service advisory.
- Audit run on 2026-12-10 exited 3. npm audit reported zero vulnerabilities.

## Acceptance criteria

- Upgrade to patched PHP 8.3-compatible versions and regenerate the lock/vendor trees.
- Record exploitability for each remaining advisory instead of claiming all are reachable.
- `composer validate` and `composer audit --locked` pass.
- Unit and PHP 8.3 staging smoke tests pass after the upgrade.
- CI runs dependency auditing.

## Work log

### 2026-12-10

- Registered the dependency-audit results from the independent review.
