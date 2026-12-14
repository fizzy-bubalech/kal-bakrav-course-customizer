import { test as base, expect, type Page, type Request, type Response } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

export { expect };

const authDir = path.join('playwright', '.auth');

function requestAction(request: Request): string | null {
  if (request.method() !== 'POST' || !request.url().includes('admin-ajax.php')) {
    return null;
  }

  const body = request.postData();
  if (!body) {
    return null;
  }

  try {
    return new URLSearchParams(body).get('action');
  } catch {
    return null;
  }
}

export function waitForAjaxAction(page: Page, action: string): Promise<Response> {
  return page.waitForResponse(
    (response) => requestAction(response.request()) === action,
    { timeout: 60_000 },
  );
}

/**
 * Wait for the plugin to finish loading properties, attaching handlers, and
 * replacing TIME inputs. Filling before this point can leave the submit button
 * disabled or let the TIME replacement overwrite values with 00.
 */
export async function waitForCourseCustomizer(page: Page): Promise<void> {
  await page.waitForFunction(
    () => (window as unknown as {
      CourseCustomizer?: { initialized?: boolean };
    }).CourseCustomizer?.initialized === true,
    undefined,
    { timeout: 30_000 },
  );
}

/**
 * Skips the whole spec when the role has no stored session, which happens on a
 * bare checkout with no E2E_*_USER credentials set.
 */
export function requireAuth(role: 'student' | 'admin'): void {
  const file = path.join(authDir, `${role}.json`);
  test.skip(!fs.existsSync(file), `No stored session for ${role}. See playwright/.env.example.`);
}

export const test = base.extend<{ consoleErrors: string[] }>({
  consoleErrors: async ({ page }, use) => {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await use(errors);
  },
});

/**
 * Completes the quiz the way a learner does.
 *
 * Observed on the staging quiz (LearnDash 4.22, Elementor quiz widget):
 * - all questions render at once inside .wpProQuiz_listItem
 * - the only visible action is `input[name="checkSingle"]` (value "סיים מבדק")
 * - it starts disabled, becomes enabled when every answer validates
 * - the plugin adds `#confirmCheckbox`; pointer events stay disabled until it is
 *   checked, so a real click is required rather than a synthetic dispatch
 *
 * The custom `save_quiz_results` request and LearnDash's native check/completion
 * requests are started by the same click. Wait for all of them before returning:
 * otherwise the next test can reset quiz state while LearnDash is still committing
 * `_sfwd-quizzes`, which makes a fresh run look like the retry cap was reached.
 */
export async function fillQuizAnswers(
  page: Page,
  values: { count: string; time: string },
): Promise<void> {
  await waitForCourseCustomizer(page);
  const items = page.locator('.wpProQuiz_listItem');
  await items.first().waitFor({ state: 'attached' });
  const total = await items.count();

  for (let i = 0; i < total; i++) {
    const item = items.nth(i);

    const minutes = item.locator('.time-minutes-input');
    if (await minutes.count()) {
      const [m, s] = values.time.split(':');
      await minutes.first().fill(m);
      await item.locator('.time-seconds-input').first().fill(s);
      continue;
    }

    const text = item.locator('textarea, input[type="text"]').first();
    if (await text.count()) {
      await text.fill(values.count);
      await text.dispatchEvent('input');
      await text.dispatchEvent('keyup');
      continue;
    }

    const choice = item.locator('input[type="radio"], input[type="checkbox"]').first();
    if (await choice.count()) {
      await choice.check();
    }
  }

  const finish = page.locator('input.wpProQuiz_button[name="checkSingle"]').first();
  await expect(finish).toBeEnabled({ timeout: 20_000 });

  const checkbox = page.locator('#confirmCheckbox');
  if (await checkbox.count()) {
    await checkbox.check();
  }

  await expect(finish).toHaveCSS('pointer-events', 'auto', { timeout: 10_000 });
}

export async function completeQuiz(
  page: Page,
  values: { count: string; time: string },
): Promise<void> {
  await fillQuizAnswers(page, values);
  const finish = page.locator('input.wpProQuiz_button[name="checkSingle"]').first();

  const nativeCheck = waitForAjaxAction(page, 'ld_adv_quiz_pro_ajax');
  const nativeCompletion = waitForAjaxAction(page, 'wp_pro_quiz_completed_quiz');
  const customSave = waitForAjaxAction(page, 'save_quiz_results');

  await finish.click({ timeout: 20_000 });

  const [customResponse, nativeCheckResponse, nativeCompletionResponse] = await Promise.all([
    customSave,
    nativeCheck,
    nativeCompletion,
  ]);

  expect(nativeCheckResponse.ok(), 'native quiz check request failed').toBe(true);
  expect(nativeCompletionResponse.ok(), 'native quiz completion request failed').toBe(true);
  const customPayload = await customResponse.json();
  expect(
    customPayload,
    `save_quiz_results did not succeed: ${JSON.stringify(customPayload)}`,
  ).toMatchObject({ success: true });
}

export async function openQuiz(page: Page, overridePath?: string): Promise<void> {
  const quizPath = overridePath ?? process.env.E2E_QUIZ_PATH;
  test.skip(!quizPath, 'E2E_QUIZ_PATH not set');
  await page.goto(quizPath as string);
  await expect(page.locator('.wpProQuiz_content')).toBeVisible();
  await waitForCourseCustomizer(page);
}
