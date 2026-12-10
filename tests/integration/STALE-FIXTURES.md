# Stale integration fixtures

`IntegrationTestCase` now tracks every exercise it creates and removes the related
`ini_results` rows and the `ini_exercises` row in `tearDown()`. This prevents new leaks
from a failing test.

Fixtures created before that change may still exist on the staging database. They are
recorded here for the main session to inspect and delete. Do not bulk-delete them from a
feature worktree; confirm the rows are test data first.

Read-only audit (staging only):

```sql
SELECT e.exercise_id, e.exercise_name, e.exercise_type, COUNT(r.result_id) AS result_rows
FROM ini_exercises e
LEFT JOIN ini_results r ON r.exercise_id = e.exercise_id
WHERE e.exercise_name LIKE 'fixture\_%'
GROUP BY e.exercise_id, e.exercise_name, e.exercise_type
ORDER BY e.exercise_id;
```

Also inspect fixture users and result rows left by a previous run:

```sql
SELECT COUNT(*) AS fixture_exercises
FROM ini_exercises
WHERE exercise_name LIKE 'fixture\_%';

SELECT COUNT(*) AS fixture_results
FROM ini_results r
JOIN ini_exercises e ON e.exercise_id = r.exercise_id
WHERE e.exercise_name LIKE 'fixture\_%';
```

The worktree had no Docker access when this ticket ran, so the audit was not executed
against staging. The main session owns any inspection and deletion.
