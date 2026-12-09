import { expect, requireAuth, test } from '../../helpers/quiz';
import { sql } from '../../helpers/db';

/**
 * Admin flows.
 *
 * Intended behaviour (maintainer, 2026-12-09):
 * - inline min edit succeeds and enforces min <= max
 * - deleting an exercise asks for confirmation
 * - report download produces a valid XLSX and never crashes on a deleted user
 */

const exercisesPage = '/wp-admin/admin.php?page=course-customizer-exercises';
const reportsPage = '/wp-admin/admin.php?page=course-customizer-reports';

test.describe('admin', () => {
  test.beforeEach(() => {
    requireAuth('admin');
  });

  test('inline min edit persists without changing the value', async ({ page }) => {
    const exerciseId = process.env.E2E_EXERCISE_ID;
    test.skip(!exerciseId, 'E2E_EXERCISE_ID not set');

    // The current handler always answers "Update failed" (ASTCC-BUG-003), so the
    // success assertion below is the intended behaviour, not today's behaviour.
    test.fail(true, 'ASTCC-BUG-003: inline edit always reports failure');

    await page.goto(exercisesPage);

    const row = page
      .locator('tr:has(td.trigger)')
      .filter({ hasText: new RegExp(`^\\s*${exerciseId}\\b`) })
      .first();
    await expect(row).toBeVisible();

    const cell = row.locator('td.trigger');
    const before = ((await cell.textContent()) ?? '').trim().split(/\s+/)[0];
    // The edit icon is wrapped by a hover overlay; dispatch the click directly.
    await cell.locator('.dashicons-edit').dispatchEvent('click');

    const input = cell.locator('input.edit-input');
    await input.fill(before);
    await cell.locator('.save-button').dispatchEvent('click');

    await expect(page.locator('.notice-success, .astcc-success')).toBeVisible({ timeout: 10_000 });

    const stored = sql(`SELECT min FROM ini_exercises WHERE exercise_id = ${Number(exerciseId)}`);
    expect(Number(stored)).toBe(Number(before));
  });

  test('deleting an exercise asks for confirmation', async ({ page }) => {
    await page.goto(exercisesPage);

    const row = page.locator('tr:has(td.trigger)').first();
    await expect(row).toBeVisible();

    let dialogSeen = false;
    page.once('dialog', async (dialog) => {
      dialogSeen = true;
      await dialog.dismiss();
    });

    await row.getByRole('button', { name: /Delete|מחק/i }).click();
    await page.waitForTimeout(500);

    expect(dialogSeen, 'delete must ask for confirmation').toBe(true);
  });

  test('report download produces an XLSX', async ({ page }) => {
    const exercises = process.env.E2E_REPORT_EXERCISES;
    test.skip(!exercises, 'E2E_REPORT_EXERCISES not set');

    await page.goto(reportsPage);

    // DualListbox replaces the <select> with a custom widget that has no
    // programmatic API. Select on the underlying element, then submit the form.
    await page.evaluate((ids: string[]) => {
      document.querySelectorAll<HTMLOptionElement>('select.select1 option').forEach((option) => {
        option.selected = ids.includes(option.value);
      });
    }, (exercises as string).split(',').map((value) => value.trim()));

    const [download] = await Promise.all([
      page.waitForEvent('download', { timeout: 60_000 }),
      page.getByRole('button', { name: /Generate Report|צור דו/i }).click(),
    ]);

    expect(download.suggestedFilename()).toMatch(/\.xlsx$/);
  });

  /**
   * Intended behaviour: a result whose user was deleted renders as "user deleted".
   * Current code throws Invalid cell coordinate and returns a 500, so the fixture
   * (a result row pointing at a deleted user) is not safe to seed yet.
   *
   * @see ASTCC-BUG-015
   */
  test.fixme('report tolerates a result whose user was deleted', async ({ page }) => {
    await page.goto(reportsPage);
    await page.locator('.dual-listbox__available .dual-listbox__item').first().click();
    await page.getByRole('button', { name: /Generate Report|צור דו/i }).click();

    await expect(page.locator('body')).not.toContainText('Fatal error');
  });
});
