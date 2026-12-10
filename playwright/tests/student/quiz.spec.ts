import { completeQuiz, expect, openQuiz, requireAuth, test } from '../../helpers/quiz';
import { countResults, debugLogSince, debugLogSize, latestResult, purgeResults, resetQuizAttempts } from '../../helpers/db';

/**
 * Intended behaviour (maintainer, 2026-12-09):
 * - every attempt inserts new rows; duplicates are by design
 * - current result = latest result_date, tie broken by higher result_id
 * - COUNT answers are integers inside the exercise min..max
 * - TIME answers come from the minute/second boxes and are stored as seconds
 * - TEXT answers are stored with tags stripped
 */

function expectedCountResult(): number {
  const value = Number((process.env.E2E_COUNT_ANSWER ?? '20').trim());
  if (!Number.isInteger(value) || value < 0) {
    throw new Error('E2E_COUNT_ANSWER must be a non-negative integer');
  }
  return value;
}

function expectedTimeSeconds(): number {
  const parts = (process.env.E2E_TIME_ANSWER ?? '7:30').split(':').map((part) => Number(part));
  if (parts.some((part) => !Number.isInteger(part) || part < 0)) {
    throw new Error('E2E_TIME_ANSWER must be MM:SS or HH:MM:SS');
  }
  if (parts.length === 2) {
    return parts[0] * 60 + parts[1];
  }
  if (parts.length === 3) {
    return parts[0] * 3600 + parts[1] * 60 + parts[2];
  }
  throw new Error('E2E_TIME_ANSWER must be MM:SS or HH:MM:SS');
}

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
      .toBe(before + 1);

    const latest = latestResult(user as string, exerciseId as string);
    expect(latest, 'result row missing after submit').not.toBeNull();
    expect(Number(latest?.result)).toBe(expectedCountResult());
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
      .toBe(before + 1);

    const latest = latestResult(user as string, exerciseId as string);
    expect(latest).not.toBeNull();
    // The minute and second boxes must be stored as the exact total seconds.
    expect(Number(latest?.result)).toBe(expectedTimeSeconds());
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

  test('two attempts create two rows and the newest wins', async ({ page }) => {
    const exerciseId = process.env.E2E_COUNT_EXERCISE_ID;
    const user = process.env.E2E_STUDENT_USER;
    test.skip(!exerciseId || !user, 'E2E_COUNT_EXERCISE_ID / E2E_STUDENT_USER not set');

    const before = countResults(user as string, exerciseId as string);
    const previous = latestResult(user as string, exerciseId as string);
    const submissionIds: string[] = [];

    page.on('request', (request) => {
      if (!request.url().includes('admin-ajax.php')) {
        return;
      }
      const params = new URLSearchParams(request.postData() ?? '');
      if (params.get('action') !== 'save_quiz_results') {
        return;
      }
      const submissionId = params.get('submission_id');
      if (submissionId) {
        submissionIds.push(submissionId);
      }
    });

    const submitAttempt = async (): Promise<void> => {
      await openQuiz(page);
      await completeQuiz(page, {
        count: process.env.E2E_COUNT_ANSWER ?? '20',
        time: process.env.E2E_TIME_ANSWER ?? '7:30',
      });
    };

    await submitAttempt();
    await expect
      .poll(() => countResults(user as string, exerciseId as string), { timeout: 30_000 })
      .toBe(before + 1);

    const first = latestResult(user as string, exerciseId as string);
    expect(first, 'first attempt row missing').not.toBeNull();
    expect(Number(first?.result)).toBe(expectedCountResult());
    if (previous) {
      expect(first?.result_id).toBeGreaterThan(previous.result_id);
    }

    // LearnDash repeat=1 caps attempts per quiz. Reset only the fixture user's
    // LearnDash attempt state between two legitimate attempts; custom ini_results
    // rows stay untouched and must accumulate to before + 2.
    resetQuizAttempts(user as string);

    await submitAttempt();
    await expect
      .poll(() => countResults(user as string, exerciseId as string), { timeout: 30_000 })
      .toBe(before + 2);

    const latest = latestResult(user as string, exerciseId as string);
    expect(latest, 'second attempt row missing').not.toBeNull();
    expect(latest?.result_id).toBeGreaterThan(first?.result_id as number);
    expect(Number(latest?.result)).toBe(expectedCountResult());
    expect(
      new Set(submissionIds).size,
      'each attempt must send a distinct submission_id',
    ).toBeGreaterThanOrEqual(2);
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
   *   The clone is placed outside LearnDash's native `.wpProQuiz_list` so the
   *   native checkAnswers/finish lifecycle still processes only real questions.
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
        if (!first) return;
        const nativeList = first.closest('.wpProQuiz_list');
        const nativeParent = nativeList?.parentNode;
        if (!nativeList || !nativeParent) return;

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

        // Keep the synthetic node out of LearnDash's native question list. Keeping
        // it inside makes native checkAnswers process the same question twice and
        // can prevent sendCompletedQuiz from running.
        nativeParent.insertBefore(clone, nativeList.nextSibling);
        injected = true;
      };

      const observer = new MutationObserver(injectOrdinaryQuestion);
      observer.observe(document, { childList: true, subtree: true });
      injectOrdinaryQuestion();
    });

    await openQuiz(page);
    await expect(page.locator('.astcc-ordinary-question')).toHaveCount(1);
    await expect(page.locator('.wpProQuiz_list > .astcc-ordinary-question')).toHaveCount(0);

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
   * ASTCC-SEC-001: a quiz submission must not append request data, answers,
   * nonces, expressions, or the fixture user to debug.log.
   */
  test('submission appends no PII to debug.log', async ({ page }) => {
    const exerciseId = process.env.E2E_COUNT_EXERCISE_ID;
    const user = process.env.E2E_STUDENT_USER;
    test.skip(!exerciseId || !user, 'E2E_COUNT_EXERCISE_ID / E2E_STUDENT_USER not set');

    const before = countResults(user as string, exerciseId as string);
    const logOffset = debugLogSize();

    await openQuiz(page);
    await completeQuiz(page, {
      count: process.env.E2E_COUNT_ANSWER ?? '20',
      time: process.env.E2E_TIME_ANSWER ?? '7:30',
    });

    await expect
      .poll(() => countResults(user as string, exerciseId as string), { timeout: 30_000 })
      .toBe(before + 1);

    const appended = debugLogSince(logOffset);
    const piiMarkers = [
      /quizData/i,
      /submission_id/i,
      /my_ajax_nonce|\bnonce\b/i,
      /Expression/i,
      /answer_data/i,
      /course-customizer/i,
      new RegExp((user as string).replace(/[.*+?^${}()|[\]\\]/g, '\\$&')),
    ];
    for (const marker of piiMarkers) {
      expect(appended, `debug.log gained PII matching ${marker}`).not.toMatch(marker);
    }
  });
});