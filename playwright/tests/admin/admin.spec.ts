import fs from 'node:fs';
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

  test('inline min edit persists a changed value and stays editable', async ({ page }) => {
    const exerciseId = process.env.E2E_EXERCISE_ID;
    test.skip(!exerciseId, 'E2E_EXERCISE_ID not set');

    const fixture = sql(
      `SELECT min, max FROM ini_exercises WHERE exercise_id = ${Number(exerciseId)}`,
    );
    const [originalMin, max] = fixture.split('\t').map(Number);
    test.skip(!Number.isInteger(originalMin), 'exercise fixture row is missing');

    const candidates = [originalMin + 1, originalMin - 1, Math.min(max, originalMin + 2)]
      .filter((value) => value >= 0 && value <= max && value !== originalMin);
    const values = [...new Set(candidates)];
    test.skip(values.length === 0, 'exercise fixture has no different valid min value');

    const storedMin = (): number =>
      Number(sql(`SELECT min FROM ini_exercises WHERE exercise_id = ${Number(exerciseId)}`));

    try {
      await page.goto(exercisesPage);

      const row = page
        .locator('tr:has(td.trigger)')
        .filter({ hasText: new RegExp(`^\\s*${Number(exerciseId)}\\b`) })
        .first();
      await expect(row).toBeVisible();

      const cell = row.locator('td.trigger');
      const attemptSave = async (value: number): Promise<void> => {
        await cell.hover();
        await cell.locator('.dashicons-edit').dispatchEvent('click');

        const input = cell.locator('input.edit-input');
        await input.fill(String(value));
        await cell.locator('.save-button').dispatchEvent('click');

        await expect(cell).toHaveText(String(value), { timeout: 10_000 });
        await expect(cell.locator('input.edit-input')).toHaveCount(0);
        expect(storedMin()).toBe(value);
      };

      // A changed value must round-trip and display the integer the database kept.
      await attemptSave(values[0]);

      // A second save from the same page catches any stale listener value.
      if (values[1] !== undefined) {
        await attemptSave(values[1]);
        await expect(cell).toHaveText(String(values[1]));
      }

      // The cell remains editable after a save.
      await cell.hover();
      await expect(cell.locator('.dashicons-edit')).toBeVisible();
    } finally {
      // Always restore the fixture, including after a failed assertion.
      sql(`UPDATE ini_exercises SET min = ${Number(originalMin)} WHERE exercise_id = ${Number(exerciseId)}`);
    }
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

    const filePath = await download.path();
    expect(filePath, 'download has no local file').not.toBeNull();
    const file = fs.readFileSync(filePath as string);
    expect(file.subarray(0, 4).toString('hex'), 'XLSX must be a ZIP archive').toBe('504b0304');
    const archiveText = file.toString('latin1');
    expect(archiveText).toContain('[Content_Types].xml');
    expect(archiveText).toContain('xl/workbook.xml');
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
