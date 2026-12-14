# Course Customizer

## Description

Course Customizer is a WordPress plugin designed to enhance LearnDash courses with custom exercises, advanced quiz handling, and detailed result tracking. It provides both admin-side management tools and front-end enhancements for quizzes and course content.
Version: 0.4.0
Author: AST

## Features

- Custom exercise management
- Advanced quiz answer validation and storage
- Detailed results management with filtering and sorting capabilities
- Data visualization for exercise results
- Expression evaluation within course content
- Time-based exercise support
- Integration with LearnDash quizzes
- Generate admin reports

## Installation

1. Upload the `course-customizer` folder to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress

## Usage

### Admin Interface

- **Manage Exercises**: Add, edit, and delete custom exercises
- **Manage Results**: View, filter, and manage user results for exercises
- **Admin Reports**: Export a workbook with one cell per learner and exercise. The cell
  holds that learner's latest attempt, ordered by `result_date DESC, result_id DESC`.
  Older attempts are not included. Formula-looking text stays an explicit string cell.

### Shortcodes

- `[data_visualization exercises="Exercise1, Exercise2"]`: Displays a graph of results for specified exercises.

- `[user_results_table]`: Displays a table of the current user's exercise results.

- `[eval formula="expression"]` : an alternative to the `%%expression%%` syntax.

- `[quiz_completed_redirect url="URL"]` upon the ajax request submit_all_answer redirects to the url after 3 seconds.

- `[require_quiz quiz_id ="ID"]` checks if the given quiz of the quiz_id has been completed, redirects to the quiz if not.

### Quiz Integration

The plugin automatically integrates with LearnDash quizzes, providing:
- Custom answer validation
- Automatic result storage
- Time-based question support

### Expression Evaluation

Use `%%expression%%` syntax within course content to evaluate custom expressions based on user exercise results.
The `[eval formula="EXPRESSION"]` shortcode is also supported.

Expressions are restricted to arithmetic, comparison operators, and exercise variables. Function
calls, including `int()` and PHP/Symfony `constant()`, are rejected. Numeric results are rounded
to whole numbers; TIME expressions are formatted as time values.

## Requirements

- WordPress 7.2+
- PHP 8.3+
- LearnDash LMS plugin

## Configuration

1. After activation, visit the 'Course Customizer' menu in the WordPress admin panel
2. Set up exercises in the 'Exercises' submenu

## Local ticket tracking

Tech-debt and refactor work is tracked in plain Markdown under `docs/tickets/`. No network, tokens, or external tracker required.

```bash
just tickets
just tickets-p0
just ticket ASTCC-SEC-001
just start ASTCC-SEC-001
just done ASTCC-SEC-001
just tickets-index
just roadmap
just roadmap-json
just roadmap-validate
just next
just next-json
```

The roadmap has an explicit production release candidate block and a locked next-release
block. `just next` selects candidate tickets only. When the candidate is complete it
reports `production release candidate ready` and never starts next-release work.

Direct CLI:

```bash
python3 scripts/tickets.py list
python3 scripts/tickets.py show ASTCC-SEC-001
python3 scripts/tickets.py list --json
python3 scripts/tickets.py roadmap --validate
python3 scripts/tickets.py next --json
```

See `docs/tickets/README.md` for the format and `AGENTS.md` for agent conventions. The original analysis snapshot is in `docs/tech-debt/`.

## Release and release-candidate naming

Stable release tags use `vX.Y.Z`. Release candidate tags use `vX.Y.Z-rcN`, where
`N` is a nonnegative integer, for example `v1.2.0-rc1`. The tag version, including
any `-rcN` suffix, must match the plugin `Version:` header, the
`COURSE_CUSTOMIZER_VERSION` constant, and the topmost `README.md` changelog
heading exactly. The release guard rejects other prerelease labels, leading zeros,
and build metadata.

Prepare or publish a release with the local graduation helper. It is a dry run by
default and never publishes unless the user passes `--push`:

```bash
workflow-scripts/graduate-release.sh vX.Y.Z-rcN
workflow-scripts/graduate-release.sh vX.Y.Z --push
```

`--prepare-only` performs the local merge, version bump, checks, package
verification, and annotated tag without any remote write. The helper never calls a
publication API and never moves an existing tag. The tag workflow marks a GitHub
release as a prerelease only when the tag contains `-rc`, so stable tags remain normal
releases. After the user publishes, inspect the release with
`gh release view <tag> --json isPrerelease,isDraft,assets`.

## Changelog

### 0.4.1-rc2

- Release candidate 0.4.1-rc2 for the 0.4.1 release.

### 0.4.1-rc1

- Release candidate 0.4.1-rc1 for the 0.4.1 release.

### 0.4.0

- Security: restricted expression evaluation to arithmetic, comparison, and exercise
  variables. Function calls are rejected, including `int()` and `constant()`, and
  expression result handling no longer exposes user data.
- Security: quiz answers are validated and deduplicated on the server, and result
  saving is idempotent across retakes.
- Security: admin and front-end AJAX handlers now enforce explicit capability and nonce
  checks.
- Output: escaped admin and front-end rendering, neutralized formula-looking text in XLSX
  exports, and protected report and archive filenames.
- Database: schema changes and result indexes now use versioned migrations that are safe
  to rerun.
- Correctness: fixed latest-attempt ordering, TIME result formatting, inline exercise
  editing, deleted-user labels, mixed quiz answer tracking, and report totals.
- Testing and release: added PHPUnit, static analysis, Node, Python, fuzz, and Playwright
  suites, production-parity CI, tag version guard, and archive verification. Replaced the
  destructive `dev2main` recipe with a merge-based release.
- Operations: staging now matches production PHP and MariaDB, uses the Memcached object
  cache drop-in, and documents the release checklist.

### 0.3.7

- TIME based question how have specific time input fields.

### 0.3.6

- Security fixes
- Updated dependencies

### 0.3.5

- Bug fix caused by changing מבחן to מבדק accross the site 

### 0.3.4

- Changed quiz script so not every quiz has it's nav buttons disabled
- Only the first completed quiz of every course gets removed after being quiz_completed 

### 0.3.3

- Working text questions and basic report creation

### 0.3.2

- Saving Text based results to db

### 0.3.1

- Small bug fixes

### 0.3.0

- Added text based exercises 
- Changed is_time to exercise_type
- Added Reports admin page for generating xlsx of all resutlts of specified exercies
- Moved to 0.3.0 since is_time might be breaking

### 0.2.11

- Changed the way variables are rounded when evaluating expressions. 

### 0.2.10

- Fixed bug where substring detected as function call.

### 0.2.9

- Fixed deleting and adding exercises.

### 0.2.8 

- Added min and max values for exercies in the exercises table. when filling in asnwers the checks makes sure the value given is between the min and max.
- Added the `[user_display_name]` shortcode which returns the current user's display. 
- Optimized the answer checker. Now registers any input imidiatly.
- Added special messages if the user provides answers out of the min max bounds. 
- Added checkbox to quiz with message clearfing the one-time nature of the quiz 
- Move shortcodes to their own class in /includs 
- Added css to disable future lessons in course page 
- Added a script in lessons that disables the "Next Lesson" button if the next lesson hasn't been completed. 

### 0.2.7

- Fixed a bug that didn't let the user submit answers after filling them out

### 0.2.6

- Added one page quiz support

### 0.2.5

- Bug fixes

### 0.2.4

- Added forced integer output for expressions with int() 

- Added require_quiz shortcode to force linear course progression 

### 0.2.3 

- Changed the `[url_redirect]` shortcode to `[quiz_completed_redirect url="URL"]` and it's now using js ajax request when the quiz is submitted

### 0.2.2

- Added `[url_redirect url="URL"]` shortcode 

### 0.2.1

- Updated quiz validation to be check mark and cross mark.

### 0.2.0

- Added data visualization features

- Improved quiz integration

- Enhanced admin interface for result management

### 0.1.0

- Initial release
