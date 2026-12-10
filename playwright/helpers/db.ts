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

export function wpCli(args: string[], input?: string): string {
  assertSafeBrowserEnvironment();
  // The ddev docker socket needs the docker group. `newgrp` obtains it without a
  // re-login, which keeps this working from CI and from agent shells alike.
  const command = ['ddev', 'wp', ...args.map((arg) => `'${arg.replace(/'/g, `'\\''`)}'`)].join(' ');
  return execFileSync('newgrp', ['docker', '-c', command], {
    cwd: projectDir,
    input,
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

/**
 * LearnDash caps attempts per quiz. Clearing the E2E user's statistics lets each
 * run start from a clean quiz, without touching real learners.
 */
export function resetQuizAttempts(userLogin: string): void {
  assertSafeDestructiveUser(userLogin);
  const userId = sql(`SELECT ID FROM ini_users WHERE user_login = '${userLogin}'`);
  if (!userId) {
    throw new Error(`[e2e] user not found: ${userLogin}`);
  }

  const refs = sql(`SELECT statistic_ref_id FROM ini_learndash_pro_quiz_statistic_ref WHERE user_id = ${userId}`);
  if (refs !== '') {
    const list = refs.split('\n').map((value) => Number(value)).join(',');
    sql(`DELETE FROM ini_learndash_pro_quiz_statistic WHERE statistic_ref_id IN (${list})`);
  }
  sql(`DELETE FROM ini_learndash_pro_quiz_statistic_ref WHERE user_id = ${userId}`);
  sql(`DELETE FROM ini_learndash_user_activity WHERE user_id = ${userId} AND activity_type IN ('quiz','lesson')`);
  sql(`DELETE FROM ini_usermeta WHERE user_id = ${userId} AND meta_key IN ('_sfwd-quizzes','_sfwd-course_progress')`);
  // LearnDash reads progress through the object cache; stale entries keep the quiz locked.
  wpCli(['cache', 'flush']);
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
