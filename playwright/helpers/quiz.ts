import { test as base, expect, type Page } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

export { expect };

const authDir = path.join('playwright', '.auth');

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
 */
export async function completeQuiz(
  page: Page,
  values: { count: string; time: string },
): Promise<void> {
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
  await finish.click({ timeout: 20_000 });
}

export async function openQuiz(page: Page): Promise<void> {
  const quizPath = process.env.E2E_QUIZ_PATH;
  test.skip(!quizPath, 'E2E_QUIZ_PATH not set');
  await page.goto(quizPath as string);
  await expect(page.locator('.wpProQuiz_content')).toBeVisible();
}
