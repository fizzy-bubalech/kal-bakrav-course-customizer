---
id: "ASTCC-SEC-010"
title: "Enforce quiz prerequisites server side"
status: "done"
priority: "p1"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

The required-quiz shortcode and next-lesson script rely on browser redirects, CSS, and click
handlers. They do not protect content or URLs when they are treated as authorization gates.

## Evidence

- `src/includes/class-astcc-shortcodes.php:89-109` returns protected page content plus a JS redirect.
- `src/includes/js/course-page-script.js:19-41` disables only the rendered next-lesson link.

## Acceptance criteria

- Confirm where LearnDash already enforces progression and document that boundary.
- Enforce custom prerequisites in early server-side LearnDash access hooks.
- Restricted responses contain no protected content and no authorization bypass through direct URLs.
- Browser styling remains user experience only, never the access check.
- Integration tests cover allowed and denied users with JavaScript disabled.

## Work log

### 2026-12-10

- Registered the independent access-control review finding.
- Added a `template_redirect` gate in `src/includes/class-astcc-shortcodes.php`; it parses every
  `required_quiz` shortcode with `shortcode_parse_atts` before the template renders. Incomplete
  users get `wp_safe_redirect` to the quiz permalink and `exit`; invalid configuration gets a
  403 `wp_die`. The shortcode now only emits a fallback link and never a JavaScript redirect.
- Redirect-target decisions are testable in
  `ASTCC_Shotcodes::required_quiz_access_decision()` and
  `ASTCC_Shotcodes::required_quiz_ids_from_content()`. Unit tests cover allowed, denied,
  invalid, missing-id, and self-target cases.
- LearnDash boundary confirmed on the staging plugin: `class-ld-cpt-instance.php:588-598`
  sets `$show_content` from `learndash_user_progress_get_previous_incomplete_step()` when
  lesson progression is enabled. Lesson and topic templates render the progression message
  instead of protected content. `learndash_mark_complete()` also blocks completion out of
  order. Direct next-lesson URLs therefore do not render the next step early, so no duplicate
  custom next-lesson gate was added. The JS in `src/includes/js/course-page-script.js` remains
  UX only.
- The custom gate deliberately keeps `check_quiz_completion()` as the completion contract,
  because it reads LearnDash's `_sfwd-quizzes` pass state. It does not relax or replace
  LearnDash's own `sfwd_lms_has_access()` and `learndash_is_quiz_accessable()` checks on quiz
  access. Known limit: `check_quiz_completion()` only treats a passing attempt as complete;
  it does not distinguish an in-progress retake.
- Integration coverage is in `tests/integration/RequiredQuizAccessTest.php`; it uses the real
  staging quiz and `e2e_student` fixture, restores `_sfwd-quizzes`, and tests the pre-render
  decision plus the no-script shortcode fallback. The exiting `template_redirect` path is
  verified by the direct-browser staging check.
- PHP 8.3 integration passed: 65 tests, 334 assertions.
- Direct no-JavaScript staging browser proof used a course-linked `sfwd-lesson` containing a
  protected marker and `required_quiz` quiz ID `14339`. The final URL exactly matched
  `get_permalink(14339)`, the response was HTTP 200, and the protected marker was absent.
- A first unlinked fixture redirected to `/courses` and was rejected as invalid proof, not
  counted.
- Both temporary lessons were deleted and no learner-facing page was kept. Only staging test
  fixtures were touched; public production content is unchanged.
