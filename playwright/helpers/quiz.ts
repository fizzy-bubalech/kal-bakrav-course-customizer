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
 * Fills every question on the quiz page, then clicks LearnDash's finish button.
 *
 * The plugin disables Back/Next/Check buttons, so the student answers all
 * questions in place and finishes once.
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

    const text = item.locator('input[type="text"], textarea').first();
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

  // The plugin wraps quiz buttons with a tooltip overlay that intercepts
  // pointer events, so dispatch the click directly instead of clicking.
  const finishButton = page
    .locator('button')
    .filter({ hasText: /סיים|Finish/ })
    .filter({ visible: true })
    .first();

  if (await finishButton.count()) {
    await finishButton.dispatchEvent('click');
    return;
  }

  const finishInput = page
    .locator('input[type="button"][value*="Finish"], input[type="button"][value*="סיים"]')
    .filter({ visible: true })
    .last();

  if (await finishInput.count()) {
    await finishInput.dispatchEvent('click');
    return;
  }

  const buttons = page.locator('.wpProQuiz_button').filter({ visible: true });
  const count = await buttons.count();
  if (count > 0) {
    await buttons.nth(count - 1).click();
  }
}

export async function openQuiz(page: Page): Promise<void> {
  const quizPath = process.env.E2E_QUIZ_PATH;
  test.skip(!quizPath, 'E2E_QUIZ_PATH not set');
  await page.goto(quizPath as string);
  await expect(page.locator('.wpProQuiz_content')).toBeVisible();
}
