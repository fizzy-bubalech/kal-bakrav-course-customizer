import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { assertSafeBrowserEnvironment, assertSafeDestructiveUser } from './safety';

/**
 * Thin wrapper around wp-cli inside ddev.
 *
 * DB assertions run from the host through `ddev wp`, so a green UI test also
 * proves the row exists. Set DDEV_PROJECT_DIR when the staging project is
 * somewhere other than ~/Projects/kalbakrav.co.il.
 */

const projectDir = process.env.DDEV_PROJECT_DIR ?? path.join(process.env.HOME ?? '', 'Projects/kalbakrav.co.il');

function shellQuote(value: string): string {
  return `'${value.replace(/'/g, `'\\''`)}'`;
}

export function wpCli(args: string[], input?: string): string {
  assertSafeBrowserEnvironment();
  // The ddev docker socket needs the docker group. `newgrp` obtains it without a
  // re-login, which keeps this working from CI and from agent shells alike.
  const command = ['ddev', 'wp', ...args.map(shellQuote)].join(' ');
  return execFileSync('newgrp', ['docker', '-c', command], {
    cwd: projectDir,
    input,
    encoding: 'utf8',
    stdio: ['pipe', 'pipe', 'pipe'],
  }).trim();
}

/**
 * Exercise the real persistent object cache through a direct PHP process.
 *
 * `wp eval` and `wp cache flush` are skipped by the uPress drop-in because their
 * CLI argv is non-empty, so they can silently test the default in-memory cache.
 * The probe script clears $_SERVER['argv'] before wp-load and requires
 * wp_using_ext_object_cache() in every process.
 */
function objectCacheProbe(action: 'set' | 'get' | 'flush'): string {
  assertSafeBrowserEnvironment();
  const scriptPath = path.resolve(process.cwd(), 'tests/fixtures/object-cache-probe.php');
  const wpRoot = process.env.WP_ROOT ?? '/var/www/html/public_html';
  let host = 'kalbakrav-co-il.ddev.site';
  try {
    host = new URL(process.env.E2E_BASE_URL ?? 'https://kalbakrav-co-il.ddev.site').hostname;
  } catch {
    // Keep the documented local default; the probe only needs a stable cache-key host.
  }

  const command = [
    'ddev',
    'exec',
    'env',
    `WP_ROOT=${shellQuote(wpRoot)}`,
    `ASTCC_CACHE_PROBE_ACTION=${shellQuote(action)}`,
    `ASTCC_CACHE_PROBE_HOST=${shellQuote(host)}`,
    'php',
    shellQuote(scriptPath),
  ].join(' ');

  return execFileSync('newgrp', ['docker', '-c', command], {
    cwd: projectDir,
    encoding: 'utf8',
    stdio: ['pipe', 'pipe', 'pipe'],
  }).trim();
}

export function sql(query: string): string {
  return wpCli(['db', 'query', '--skip-column-names'], query).trim();
}

export interface ResultRow {
  result_id: number;
  user_id: number;
  exercise_id: number;
  result: string;
  result_date: string;
}

export function latestResult(userLogin: string, exerciseId: number | string): ResultRow | null {
  const row = sql(
    `SELECT r.result_id, r.user_id, r.exercise_id, r.result, r.result_date
       FROM ini_results r
       JOIN ini_users u ON u.ID = r.user_id
      WHERE u.user_login = '${userLogin}' AND r.exercise_id = ${Number(exerciseId)}
      ORDER BY r.result_date DESC, r.result_id DESC
      LIMIT 1`,
  );

  if (row === '') {
    return null;
  }

  const [result_id, user_id, exercise_id, result, result_date] = row.split('\t');

  return {
    result_id: Number(result_id),
    user_id: Number(user_id),
    exercise_id: Number(exercise_id),
    result,
    result_date,
  };
}

export function countResults(userLogin: string, exerciseId: number | string): number {
  const value = sql(
    `SELECT COUNT(*)
       FROM ini_results r
       JOIN ini_users u ON u.ID = r.user_id
      WHERE u.user_login = '${userLogin}' AND r.exercise_id = ${Number(exerciseId)}`,
  );

  return Number(value);
}

function assertNoRowsLeft(label: string, query: string): void {
  const remaining = Number(sql(query));
  if (remaining !== 0) {
    throw new Error(`[e2e] Failed to clear ${label}: ${remaining} row(s) remain`);
  }
}

/**
 * LearnDash caps attempts per quiz. Clearing the E2E user's statistics lets each
 * run start from a clean quiz, without touching real learners.
 *
 * completeQuiz() waits for the native completion AJAX before the next test starts,
 * so this reset should never race a LearnDash `_sfwd-quizzes` write. The checks
 * below make a residual native write or stale object-cache state fail loudly
 * instead of turning into a fake retry-cap failure in the next test.
 */
export function resetQuizAttempts(userLogin: string): void {
  assertSafeDestructiveUser(userLogin);
  const userId = sql(`SELECT ID FROM ini_users WHERE user_login = '${userLogin}'`);
  if (!userId) {
    throw new Error(`[e2e] user not found: ${userLogin}`);
  }

  const refs = sql(`SELECT statistic_ref_id FROM ini_learndash_pro_quiz_statistic_ref WHERE user_id = ${userId}`);
  const refIds = refs === ''
    ? []
    : refs
      .split('\n')
      .map((value) => Number(value.trim()))
      .filter((value) => Number.isInteger(value) && value > 0);

  if (refIds.length > 0) {
    const list = refIds.join(',');
    sql(`DELETE FROM ini_learndash_pro_quiz_statistic WHERE statistic_ref_id IN (${list})`);
    assertNoRowsLeft(
      'quiz statistic rows',
      `SELECT COUNT(*) FROM ini_learndash_pro_quiz_statistic WHERE statistic_ref_id IN (${list})`,
    );
  }

  sql(`DELETE FROM ini_learndash_pro_quiz_statistic_ref WHERE user_id = ${userId}`);
  assertNoRowsLeft(
    'quiz statistic references',
    `SELECT COUNT(*) FROM ini_learndash_pro_quiz_statistic_ref WHERE user_id = ${userId}`,
  );

  sql(`DELETE FROM ini_learndash_user_activity WHERE user_id = ${userId} AND activity_type IN ('quiz','lesson')`);
  assertNoRowsLeft(
    'quiz/lesson activity',
    `SELECT COUNT(*) FROM ini_learndash_user_activity WHERE user_id = ${userId} AND activity_type IN ('quiz','lesson')`,
  );

  sql(`DELETE FROM ini_usermeta WHERE user_id = ${userId} AND meta_key IN ('_sfwd-quizzes','_sfwd-course_progress')`);
  assertNoRowsLeft(
    'quiz progress metadata',
    `SELECT COUNT(*) FROM ini_usermeta WHERE user_id = ${userId} AND meta_key IN ('_sfwd-quizzes','_sfwd-course_progress')`,
  );

  // LearnDash reads progress through the persistent object cache. Prove the real
  // backend is active and cross-process, then flush it and prove the probe is gone.
  // A default in-memory fallback must not pass this check.
  const probeSet = objectCacheProbe('set');
  if (probeSet !== 'set') {
    throw new Error(`[e2e] Object-cache probe set failed: ${probeSet}`);
  }
  const probeBeforeFlush = objectCacheProbe('get');
  if (probeBeforeFlush !== 'present') {
    throw new Error(`[e2e] Object-cache probe did not survive a process: ${probeBeforeFlush}`);
  }
  const probeFlush = objectCacheProbe('flush');
  if (probeFlush !== 'flushed') {
    throw new Error(`[e2e] Object-cache flush failed: ${probeFlush}`);
  }
  const probeAfterFlush = objectCacheProbe('get');
  if (probeAfterFlush !== 'cleared') {
    throw new Error(`[e2e] Object-cache flush left a stale probe: ${probeAfterFlush}`);
  }
}

/** Removes E2E rows so repeated runs do not pollute admin reports. */
export function purgeResults(userLogin: string): void {
  assertSafeDestructiveUser(userLogin);
  const userId = sql(`SELECT ID FROM ini_users WHERE user_login = '${userLogin}'`);
  if (!userId) {
    return;
  }
  sql(`DELETE FROM ini_results WHERE user_id = ${userId}`);
}

/**
 * Grants or revokes LearnDash course access for an allowed E2E fixture user,
 * then flushes the persistent object cache so web requests see the change.
 */
export function setCourseAccess(userLogin: string, courseId: number, grant: boolean): void {
  assertSafeDestructiveUser(userLogin);
  const safeCourseId = Math.trunc(courseId);
  if (!Number.isInteger(safeCourseId) || safeCourseId < 1) {
    throw new Error(`[e2e] Invalid courseId: ${courseId}`);
  }
  const removeFlag = grant ? 'false' : 'true';
  wpCli([
    'eval',
    `$u = get_user_by('login', '${userLogin}'); if (!$u) { exit(1); } ld_update_course_access((int) $u->ID, ${safeCourseId}, ${removeFlag});`,
  ]);
  const flushed = objectCacheProbe('flush');
  if (flushed !== 'flushed') {
    throw new Error(`[e2e] Object-cache flush failed after course access change: ${flushed}`);
  }
}

/** Resolves the relative URL of a LearnDash quiz inside a specific course context. */
export function quizStepPath(quizId: number, courseId: number): string {
  const safeQuizId = Math.trunc(quizId);
  const safeCourseId = Math.trunc(courseId);
  const relative = wpCli([
    'eval',
    `echo wp_make_link_relative(learndash_get_step_permalink(${safeQuizId}, ${safeCourseId}));`,
  ]);
  if (!relative || !relative.startsWith('/')) {
    throw new Error(`[e2e] Could not resolve step permalink for quiz ${safeQuizId} in course ${safeCourseId}: ${relative}`);
  }
  return relative;
}

/** Returns the current staging debug.log size, or 0 when the file does not exist. */
export function debugLogSize(): number {
  const output = wpCli([
    'eval',
    'echo is_file(WP_CONTENT_DIR . "/debug.log") ? filesize(WP_CONTENT_DIR . "/debug.log") : 0;',
  ]);

  return Number(output || 0);
}

/**
 * Reads debug.log from a byte offset so a test can inspect only the content that
 * a quiz submission appended. This is deliberately not a line count: a plugin
 * line can contain student data without the words "course-customizer".
 */
export function debugLogSince(offset: number): string {
  const safeOffset = Math.max(0, Math.trunc(offset));
  return wpCli([
    'eval',
    `$file = WP_CONTENT_DIR . "/debug.log"; if (is_file($file) && filesize($file) > ${safeOffset}) { echo (string) file_get_contents($file, false, null, ${safeOffset}); }`,
  ]);
}
