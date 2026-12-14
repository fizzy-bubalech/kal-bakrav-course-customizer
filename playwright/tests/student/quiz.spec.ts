import { completeQuiz, expect, fillQuizAnswers, openQuiz, requireAuth, test, waitForAjaxAction } from '../../helpers/quiz';
import {
  countResults,
  debugLogSince,
  debugLogSize,
  latestResult,
  purgeResults,
  quizStepPath,
  resetQuizAttempts,
  setCourseAccess,
} from '../../helpers/db';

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

  /**
   * ASTCC-BUG-022 / ASTCC-TOOL-014: a student enrolled only in a secondary
   * shared-step course must persist all מבדק results instead of getting 403.
   */
  test('secondary shared-step course student submits quiz and persists results', async ({ page }) => {
    const user = process.env.E2E_STUDENT_USER;
    test.skip(!user, 'E2E_STUDENT_USER not set');

    const sharedQuizId = 1366;
    const secondaryCourseId = 1504;
    const countExerciseId = 7;
    const timeExerciseId = 4;
    const textExerciseId = 18;

    const beforeCount = countResults(user as string, countExerciseId);
    const beforeTime = countResults(user as string, timeExerciseId);
    const beforeText = countResults(user as string, textExerciseId);

    setCourseAccess(user as string, secondaryCourseId, true);
    try {
      const sharedQuizPath = quizStepPath(sharedQuizId, secondaryCourseId);
      await openQuiz(page, sharedQuizPath);
      await completeQuiz(page, {
        count: process.env.E2E_COUNT_ANSWER ?? '20',
        time: process.env.E2E_TIME_ANSWER ?? '7:30',
      });

      await expect
        .poll(() => countResults(user as string, countExerciseId), { timeout: 30_000 })
        .toBe(beforeCount + 1);
      await expect
        .poll(() => countResults(user as string, timeExerciseId), { timeout: 30_000 })
        .toBe(beforeTime + 1);
      await expect
        .poll(() => countResults(user as string, textExerciseId), { timeout: 30_000 })
        .toBe(beforeText + 1);

      expect(Number(latestResult(user as string, countExerciseId)?.result)).toBe(expectedCountResult());
      expect(Number(latestResult(user as string, timeExerciseId)?.result)).toBe(expectedTimeSeconds());
      expect((latestResult(user as string, textExerciseId)?.result ?? '').length).toBeGreaterThan(0);
    } finally {
      setCourseAccess(user as string, secondaryCourseId, false);
    }
  });

  /**
   * ASTCC-BUG-023 / ASTCC-TOOL-014: a transient save_quiz_results failure must
   * not let LearnDash finish or burn the single attempt, and retrying must reuse
   * the same submission_id and persist once.
   */
  test('failed save_quiz_results blocks LearnDash finish and succeeds on retry', async ({ page }) => {
    const exerciseId = process.env.E2E_COUNT_EXERCISE_ID;
    const user = process.env.E2E_STUDENT_USER;
    test.skip(!exerciseId || !user, 'E2E_COUNT_EXERCISE_ID / E2E_STUDENT_USER not set');

    const before = countResults(user as string, exerciseId as string);
    const submissionIds: string[] = [];
    const nativeActions: string[] = [];
    let saveAttempts = 0;

    page.on('request', (request) => {
      if (request.method() !== 'POST' || !request.url().includes('admin-ajax.php')) {
        return;
      }
      const params = new URLSearchParams(request.postData() ?? '');
      const action = params.get('action');
      if (action === 'ld_adv_quiz_pro_ajax' || action === 'wp_pro_quiz_completed_quiz') {
        nativeActions.push(action);
      }
    });

    await page.route('**/wp-admin/admin-ajax.php*', async (route) => {
      const postData = route.request().postData() ?? '';
      const params = new URLSearchParams(postData);
      if (params.get('action') !== 'save_quiz_results') {
        await route.continue();
        return;
      }

      saveAttempts += 1;
      const submissionId = params.get('submission_id');
      if (submissionId) {
        submissionIds.push(submissionId);
      }

      if (saveAttempts === 1) {
        await route.fulfill({
          status: 500,
          contentType: 'application/json',
          body: JSON.stringify({ success: false, data: { message: 'Simulated save failure' } }),
        });
        return;
      }

      await route.continue();
    });

    await openQuiz(page);
    await fillQuizAnswers(page, {
      count: process.env.E2E_COUNT_ANSWER ?? '20',
      time: process.env.E2E_TIME_ANSWER ?? '7:30',
    });

    const finish = page.locator('input.wpProQuiz_button[name="checkSingle"]').first();
    const firstSave = waitForAjaxAction(page, 'save_quiz_results');
    await finish.click({ timeout: 20_000 });

    const firstResponse = await firstSave;
    expect(firstResponse.status()).toBe(500);
    await expect(page.locator('#courseCustomizerError')).toBeVisible();
    await expect(finish).toBeVisible();
    await expect(finish).toBeEnabled();

    await page.waitForTimeout(1000);
    expect(nativeActions, 'LearnDash must not complete the quiz when custom save fails').toEqual([]);
    expect(countResults(user as string, exerciseId as string)).toBe(before);

    const retrySave = waitForAjaxAction(page, 'save_quiz_results');
    const nativeCheck = waitForAjaxAction(page, 'ld_adv_quiz_pro_ajax');
    const nativeCompletion = waitForAjaxAction(page, 'wp_pro_quiz_completed_quiz');
    await finish.click({ timeout: 20_000 });

    const [retryResponse, nativeCheckResponse, nativeCompletionResponse] = await Promise.all([
      retrySave,
      nativeCheck,
      nativeCompletion,
    ]);

    expect(retryResponse.ok()).toBe(true);
    expect(await retryResponse.json()).toMatchObject({ success: true });
    expect(nativeCheckResponse.ok()).toBe(true);
    expect(nativeCompletionResponse.ok()).toBe(true);
    await expect(page.locator('#courseCustomizerError')).toHaveCount(0);

    expect(submissionIds.length).toBe(2);
    expect(submissionIds[0]).toBe(submissionIds[1]);

    await expect
      .poll(() => countResults(user as string, exerciseId as string), { timeout: 30_000 })
      .toBe(before + 1);
  });

  /**
   * ASTCC-BUG-024 / ASTCC-TOOL-014: failed initialization keeps finish disabled
   * with a visible error so students cannot submit untracked.
   */
  test('failed property request keeps finish button disabled with visible error', async ({ page }) => {
    const quizPath = process.env.E2E_QUIZ_PATH;
    test.skip(!quizPath, 'E2E_QUIZ_PATH not set');

    await page.route('**/wp-admin/admin-ajax.php*', async (route) => {
      const postData = route.request().postData() ?? '';
      const action = new URLSearchParams(postData).get('action');
      if (action !== 'get_questions_exercise_properties') {
        await route.continue();
        return;
      }

      await route.fulfill({
        status: 500,
        contentType: 'application/json',
        body: JSON.stringify({ success: false, data: { message: 'Simulated init failure' } }),
      });
    });

    await page.goto(quizPath as string);
    await expect(page.locator('.wpProQuiz_content')).toBeVisible();
    await expect(page.locator('#courseCustomizerError')).toBeVisible({ timeout: 20_000 });
    await expect(page.locator('input.wpProQuiz_button[name="checkSingle"]').first()).toBeDisabled();
  });

  /**
   * ASTCC-BUG-021 / ASTCC-BUG-024 / ASTCC-TOOL-014: an ordinary quiz with no
   * tracked questions re-enables the native button without showing an error.
   */
  test('ordinary quiz re-enables native finish button with no error banner', async ({ page }) => {
    const quizPath = process.env.E2E_QUIZ_PATH;
    test.skip(!quizPath, 'E2E_QUIZ_PATH not set');

    const propertiesResponse = waitForAjaxAction(page, 'get_questions_exercise_properties');
    await page.route('**/wp-admin/admin-ajax.php*', async (route) => {
      const postData = route.request().postData() ?? '';
      const action = new URLSearchParams(postData).get('action');
      if (action !== 'get_questions_exercise_properties') {
        await route.continue();
        return;
      }

      const response = await route.fetch();
      const body = await response.json();
      if (body?.success && body.data && typeof body.data === 'object') {
        for (const key of Object.keys(body.data)) {
          body.data[key] = {
            is_time: 0,
            min: null,
            max: null,
            exercise_type: null,
          };
        }
      }
      await route.fulfill({ response, json: body });
    });

    await page.goto(quizPath as string);
    await expect(page.locator('.wpProQuiz_content')).toBeVisible();
    await propertiesResponse;

    await expect(page.locator('input.wpProQuiz_button[name="checkSingle"]').first()).toBeEnabled({ timeout: 20_000 });
    await expect(page.locator('#courseCustomizerError')).toHaveCount(0);
    await expect(page.locator('#confirmCheckbox')).toHaveCount(0);
  });
});