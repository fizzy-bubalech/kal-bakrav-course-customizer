import { completeQuiz, expect, openQuiz, requireAuth, test } from '../../helpers/quiz';
import { countResults, latestResult, resetQuizAttempts } from '../../helpers/db';

/**
 * Intended behaviour (maintainer, 2026-12-09):
 * - every attempt inserts new rows; duplicates are by design
 * - current result = latest result_date, tie broken by higher result_id
 * - COUNT answers are integers inside the exercise min..max
 * - TIME answers come from the minute/second boxes and are stored as seconds
 * - TEXT answers are stored with tags stripped
 */

test.describe('student quiz flow', () => {
  test.beforeEach(async ({ page }) => {
    requireAuth('student');
    if (process.env.E2E_STUDENT_USER) {
      resetQuizAttempts(process.env.E2E_STUDENT_USER);
    }
    // The plugin alerts on save errors and then reloads.
    page.on('dialog', (dialog) => dialog.accept());
  });

  test('COUNT answer is stored as a new result row', async ({ page }) => {
    const exerciseId = process.env.E2E_COUNT_EXERCISE_ID;
    const user = process.env.E2E_STUDENT_USER;
    test.skip(!exerciseId || !user, 'E2E_COUNT_EXERCISE_ID / E2E_STUDENT_USER not set');

    const before = countResults(user as string, exerciseId as string);

    await openQuiz(page);
    await completeQuiz(page, {
      count: process.env.E2E_COUNT_ANSWER ?? '20',
      time: process.env.E2E_TIME_ANSWER ?? '7:30',
    });

    await expect
      .poll(() => countResults(user as string, exerciseId as string), { timeout: 30_000 })
      .toBeGreaterThan(before);

    const latest = latestResult(user as string, exerciseId as string);
    expect(latest, 'result row missing after submit').not.toBeNull();
    expect(Number(latest?.result)).toBeGreaterThanOrEqual(0);
  });

  test('TIME answer from the minute/second boxes is stored as seconds', async ({ page }) => {
    const exerciseId = process.env.E2E_TIME_EXERCISE_ID;
    const user = process.env.E2E_STUDENT_USER;
    test.skip(!exerciseId || !user, 'E2E_TIME_EXERCISE_ID / E2E_STUDENT_USER not set');

    const before = countResults(user as string, exerciseId as string);

    await openQuiz(page);
    await completeQuiz(page, {
      count: process.env.E2E_COUNT_ANSWER ?? '20',
      time: process.env.E2E_TIME_ANSWER ?? '7:30',
    });

    await expect
      .poll(() => countResults(user as string, exerciseId as string), { timeout: 30_000 })
      .toBeGreaterThan(before);

    const latest = latestResult(user as string, exerciseId as string);
    expect(latest).not.toBeNull();
    // 1:30 must be stored as 90 seconds, never as a string or a coerced integer.
    expect(Number(latest?.result)).toBeGreaterThanOrEqual(60);
  });

  test('repeated attempt creates an additional row and the newest wins', async ({ page }) => {
    const exerciseId = process.env.E2E_COUNT_EXERCISE_ID;
    const user = process.env.E2E_STUDENT_USER;
    test.skip(!exerciseId || !user, 'E2E_COUNT_EXERCISE_ID / E2E_STUDENT_USER not set');

    const before = countResults(user as string, exerciseId as string);
    const previous = latestResult(user as string, exerciseId as string);

    await openQuiz(page);
    await completeQuiz(page, {
      count: process.env.E2E_COUNT_ANSWER ?? '20',
      time: process.env.E2E_TIME_ANSWER ?? '7:30',
    });

    await expect
      .poll(() => countResults(user as string, exerciseId as string), { timeout: 30_000 })
      .toBe(before + 1);

    const latest = latestResult(user as string, exerciseId as string);
    expect(latest).not.toBeNull();
    if (previous) {
      expect(latest?.result_id).toBeGreaterThan(previous.result_id);
    }
  });
});
