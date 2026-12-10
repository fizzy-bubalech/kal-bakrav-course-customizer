---
id: "ASTCC-SEC-005"
title: "Fix auth gates and remove dead AJAX surface"
status: "done"
priority: "p1"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary
AJAX handlers use inconsistent or missing capability checks, and a logged-out endpoint is registered for a login-only handler.

## Evidence
- `src/course-customizer-php8.1.php:246-247,377,405,439` uses `read_private_posts` as the gate.
- `src/includes/class-astcc-admin.php:317-346` has a nonce check but no capability check.
- `src/includes/class-astcc-data-visualization.php:29` registers `wp_ajax_nopriv_get_user_filtered_results` although the handler requires login.

## Impact
Inconsistent authorization. Future refactors can accidentally expose data or mutations.

## Acceptance criteria
- One documented capability policy for plugin AJAX actions.
- `handle_ajax_request` checks `current_user_can()`.
- `nopriv` handler removed or given a real logged-out contract.
- Tests cover allowed and denied users.

## Notes
Prefer capability checks plus nonce, not one or the other.

## Work log

### 2026-12-10

- Documented one AJAX capability policy in `tests/README.md:32-47`. A nonce proves request
  intent, not authorization. Every handler checks capability on each invocation.
- Evidence drift: the original evidence said the student quiz handlers used
  `read_private_posts`. Current `dev` already uses `read` at
  `src/course-customizer-php8.1.php:249,286,418,446,480`. Kept `read`; did not downgrade.
  `save_quiz_results()` still rechecks the ASTCC-SEC-002 quiz entitlement and LearnDash
  progression rules after the capability and login checks.
- Admin filtered-results now requires `manage_options` in the handler itself at
  `src/includes/class-astcc-admin.php:347`. Delete-result uses the same gate and the same
  contract at `src/includes/class-astcc-admin.php:387`. Both return HTTP 403 with
  `{"success":false,"data":{"message":"Unauthorized"}}` on denial. The nonce remains a
  CSRF check only. Admin inline edit keeps its existing `manage_options` check.
- Removed `wp_ajax_nopriv_get_user_filtered_results` from
  `src/includes/class-astcc-data-visualization.php:25-28`. The public user-results
  shortcode still needs a logged-in user because the remaining handler checks the current
  user at runtime.
- Removed the `known-bug` group from `test_no_nopriv_ajax_handlers` in
  `tests/static/SourcePolicyTest.php`, so the no-`nopriv` source policy now runs in the
  default suite instead of as an expected failure.
- Added `tests/integration/AdminAjaxAuthorizationTest.php`. It uses the real
  `e2e_admin` and `e2e_student` fixture accounts, captures echoed JSON like the other
  endpoint tests, proves the admin can read filtered results, and proves the student gets
  the exact 403 Unauthorized body with no result rows for filtered-results and
  delete-result.
- No custom role or capability migration was added. This small site uses WordPress
  `read` for logged-in learners and `manage_options` for administrators.
- Verification on host PHP 8.5.13: default PHPUnit 101 tests / 156 assertions passed,
  including the now-required no-`nopriv` policy; PHPStan no errors; PHPCS clean; changed
  PHP files pass `php -l`. `git diff --check` and `roadmap --validate` were run.
- Real PHP 8.3 ddev integration in the main session corrected one false assertion.
  `test_admin_can_read_filtered_results` failed with
  `Failed asserting that null is true.` The handler uses `wp_send_json($results)`, so an
  authorized response is the raw result-row array, not a `{success,data}` envelope. The
  test now asserts an array and, when nonempty, the first row keys `result_id`,
  `user_name`, `exercise_name`, and `result_date`. Product behavior is unchanged. Re-ran
  the host suites after the correction.
- The amended integration run still belongs to the integrating main session because the
  staging plugin symlink targets the primary checkout, not this isolated worktree.
