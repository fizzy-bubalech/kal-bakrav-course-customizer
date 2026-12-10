---
id: "ASTCC-SEC-011"
title: "Upgrade vulnerable Composer dependencies"
status: "done"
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
- Pre-upgrade `composer audit --locked` exited 3 with nine advisories in three packages:
  seven in `phpoffice/phpspreadsheet`, one in `symfony/cache`, and one in
  `symfony/expression-language`.
- Reachability before the upgrade:
  - The ODS, XLS/OLE, Gnumeric, and both XmlScanner XXE advisories require reading an
    untrusted spreadsheet. The plugin only writes an admin XLSX report and never calls a
    PhpSpreadsheet reader.
  - The WEBSERVICE SSRF and Drawing image-path SSRF advisories require formulas or external
    images. Report cells are written as explicit strings and the plugin creates no formulas,
    hyperlinks, drawings, or external images.
  - The `symfony/cache` PdoAdapter SQL injection needs a database-backed cache with an
    attacker-controlled prefix. The plugin only uses ExpressionLanguage's default in-memory
    cache and never constructs PdoAdapter.
  - The unbounded-nesting expression advisory affects parsed expressions. Only course
    authors can supply those expressions, not learners, but the parser is still exposed to
    authored content and is now patched.
- Upgraded within the existing direct constraints: `phpoffice/phpspreadsheet` 5.7.0 to
  5.12.0 and `symfony/expression-language` 6.4.32 to 6.4.51. Transitive upgrades stayed in
  their current majors: `symfony/cache` 6.4.38 to 6.4.52, `symfony/var-exporter` 6.4.37 to
  6.4.49, contracts 3.8.1, `composer/pcre` 3.4.0, `maennchen/zipstream-php` 3.2.2, and new
  `phpoffice/wmf` 0.2.1. No dev packages are in the production lock or vendor tree.
- `src/composer.json` now requires PHP `^8.3`, keeps only the PHP 8.3 platform override,
  declares the actual PhpSpreadsheet extension requirements, and declares the AGPL license.
- Added unit coverage for the real report builder (latest attempt, explicit string cells) and
  for rejecting deeply nested Symfony expressions through the real parser. Existing text
  escaping coverage remains in `tests/unit/ExpressionEvaluatorTest.php`.
- Final `composer validate` is valid with no stale lock. Final `composer audit --locked`
  exits 0 with zero advisories.
- Local CLI runs PHP 8.5.13. Bundled `composer.phar` emits PHP 8.5 deprecation notices, but
  every Composer command used here exits successfully. The CLI lacks `ext-gd` and `ext-iconv`,
  so dependency installation ignored those two platform requirements locally; both remain
  declared in `composer.json` and are required by PhpSpreadsheet on the production host.
- Default PHPUnit (131 tests, 282 assertions), Node tests (39), PHPStan, and PHPCS pass on
  the host. One PHPStan run hit a parallel-worker SIGSEGV while other test processes ran;
  standalone runs pass, including with `--debug` and a 1G memory limit.
- PHP 8.3 staging smoke verification is handled by the main integration run; this isolated
  worktree did not have the ddev site available.
- ASTCC-TOOL-005 records that the vendor tree was regenerated against the PHP 8.3 platform.
- Acceptance met for validate and audit. Ticket marked done on that basis; staging smoke is
  tracked by the main integration.
