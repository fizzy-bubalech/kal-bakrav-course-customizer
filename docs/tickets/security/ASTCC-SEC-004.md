---
id: "ASTCC-SEC-004"
title: "Remove debug HTML comments that leak expressions and metric values"
status: "open"
priority: "p1"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Expression evaluation emits debug HTML comments containing expressions, variable names, and resolved values into every rendered page.

## Evidence
- `src/includes/class-astcc-expression-evaluator.php:87-120` builds and returns `<!-- Debug: ... -->` comments.

## Impact
Any visitor can view source and see expression syntax and the learner's latest metric values.

## Acceptance criteria
- No debug comments in normal output.
- If diagnostics exist, they are `WP_DEBUG` plus capability gated and never include values.
- Tests assert output contains no `Debug:` or expression strings.

## Notes
Related to ASTCC-SEC-001.

## Work log

<!-- Add dated notes here. -->
