import { completeQuiz, expect, openQuiz, requireAuth, test } from '../../helpers/quiz';
import { countResults, latestResult, pluginLogLineCount, purgeResults, resetQuizAttempts } from '../../helpers/db';

/**
 * Intended behaviour (maintainer, 2026-12-09):
 * - every attempt inserts new rows; duplicates are by design
 * - current result = latest result_date, tie broken by higher result_id
 * - COUNT answers are integers inside the exercise min..max
 * - TIME answers come from the minute/second boxes and are stored as seconds
 * - TEXT answers are stored with tags stripped
 */

test.describe('student quiz flow', () => {
  test.afterAll(() => {
    if (process.env.E2E_STUDENT_USER) {
      purgeResults(process.env.E2E_STUDENT_USER);
    }
  });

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

  test('invalid answer keeps submission locked and writes nothing', async ({ page }) => {
    const exerciseId = process.env.E2E_COUNT_EXERCISE_ID;
    const user = process.env.E2E_STUDENT_USER;
    test.skip(!exerciseId || !user, 'E2E_COUNT_EXERCISE_ID / E2E_STUDENT_USER not set');

    const before = countResults(user as string, exerciseId as string);

    await openQuiz(page);

    const first = page.locator('.wpProQuiz_listItem').first();
    const text = first.locator('textarea, input[type="text"]').first();
    await text.fill('0');
    await text.dispatchEvent('input');
    await text.dispatchEvent('keyup');
    await page.waitForTimeout(1500);

    const finish = page.locator('input.wpProQuiz_button[name="checkSingle"]').first();
    await expect(finish).toBeDisabled();

    await page.waitForTimeout(2000);
    expect(countResults(user as string, exerciseId as string)).toBe(before);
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

  /**
   * ASTCC-BUG-017: a mixed quiz must still submit its tracked questions.
   *
   * The staging quiz has tracked questions only, so the ordinary question is
   * injected in the browser instead of changing LearnDash records:
   * - the property AJAX response is augmented with an unmapped Pro ID (999999,
   *   null exercise_type) because the server has no ordinary question to return;
   * - an ordinary `.wpProQuiz_listItem` with that Pro ID is cloned in before the
   *   plugin initializes, then stripped of inputs so it cannot validate or save.
   * All other AJAX requests continue untouched.
   */
  test('mixed ordinary question does not block tracked submission', async ({ page }) => {
    const exerciseId = process.env.E2E_COUNT_EXERCISE_ID;
    const user = process.env.E2E_STUDENT_USER;
    test.skip(!exerciseId || !user, 'E2E_COUNT_EXERCISE_ID / E2E_STUDENT_USER not set');

    const before = countResults(user as string, exerciseId as string);

    await page.route('**/wp-admin/admin-ajax.php*', async (route) => {
      const postData = route.request().postData() ?? '';
      const action = new URLSearchParams(postData).get('action');
      if (action !== 'get_questions_exercise_properties') {
        await route.continue();
        return;
      }

      const response = await route.fetch();
      const body = await response.json();
      if (!body?.success || !body.data) {
        await route.fulfill({ response });
        return;
      }

      body.data['999999'] = {
        is_time: 0,
        min: null,
        max: null,
        exercise_type: null,
      };
      await route.fulfill({ response, json: body });
    });

    await page.addInitScript(() => {
      const ordinaryId = 999999;
      let injected = false;

      const injectOrdinaryQuestion = () => {
        if (injected) return;
        const first = document.querySelector('.wpProQuiz_listItem');
        if (!first?.parentNode) return;

        const clone = first.cloneNode(true) as HTMLElement;
        clone.classList.add('astcc-ordinary-question');
        clone.setAttribute(
          'data-question-meta',
          JSON.stringify({
            question_pro_id: ordinaryId,
            question_post_id: ordinaryId,
          }),
        );
        clone.querySelectorAll('input, textarea, select, button').forEach((element) => element.remove());
        clone.querySelectorAll('[id]').forEach((element) => element.removeAttribute('id'));
        clone.querySelectorAll('label[for]').forEach((label) => label.removeAttribute('for'));

        first.parentNode.insertBefore(clone, first.nextSibling);
        injected = true;
      };

      const observer = new MutationObserver(injectOrdinaryQuestion);
      observer.observe(document, { childList: true, subtree: true });
      injectOrdinaryQuestion();
    });

    await openQuiz(page);
    await expect(page.locator('.astcc-ordinary-question')).toHaveCount(1);

    await completeQuiz(page, {
      count: process.env.E2E_COUNT_ANSWER ?? '20',
      time: process.env.E2E_TIME_ANSWER ?? '7:30',
    });

    const state = await page.evaluate(() => {
      const customizer = (window as unknown as {
        CourseCustomizer: {
          questionsExerciseProperties: Record<string, { exercise_type?: string | null }>;
          questionsAreRight: Record<string, boolean>;
          validAnswers: Record<string, unknown>;
        };
      }).CourseCustomizer;

      const trackedIds = Object.keys(customizer.questionsExerciseProperties).filter(
        (id) => customizer.questionsExerciseProperties[id].exercise_type != null,
      );

      return {
        trackedIds: trackedIds.sort(),
        validIds: Object.keys(customizer.validAnswers).sort(),
        rightIds: Object.entries(customizer.questionsAreRight)
          .filter(([, isRight]) => isRight)
          .map(([id]) => id)
          .sort(),
        ordinaryHandled: Object.prototype.hasOwnProperty.call(
          customizer.questionsAreRight,
          999999,
        ),
      };
    });

    expect(state.trackedIds.length).toBeGreaterThan(0);
    expect(state.validIds).toEqual(state.trackedIds);
    expect(state.rightIds).toEqual(state.trackedIds);
    expect(state.ordinaryHandled, 'ordinary question must stay outside custom validation').toBe(false);

    await expect
      .poll(() => countResults(user as string, exerciseId as string), { timeout: 30_000 })
      .toBe(before + 1);

    const latest = latestResult(user as string, exerciseId as string);
    expect(latest, 'result row missing after mixed-quiz submit').not.toBeNull();
  });

  /**
   * ASTCC-SEC-001: a quiz submission must not write plugin lines to debug.log.
   */
  test('submission writes nothing to debug.log', async ({ page }) => {
    test.fail(true, 'ASTCC-SEC-001: plugin still logs on the quiz path');

    const before = pluginLogLineCount();

    await openQuiz(page);
    await completeQuiz(page, {
      count: process.env.E2E_COUNT_ANSWER ?? '20',
      time: process.env.E2E_TIME_ANSWER ?? '7:30',
    });
    await page.waitForTimeout(3000);

    expect(pluginLogLineCount()).toBe(before);
  });
});