import { expect, test, type Page } from '@playwright/test';

/**
 * ASTCC-BUG-007: optional browser check for the student results table.
 *
 * Set E2E_RESULTS_TABLE_PATH to a page that contains the [user_results_table]
 * shortcode. Without it the spec skips, so a bare checkout stays green.
 */
const resultsTablePath = process.env.E2E_RESULTS_TABLE_PATH?.trim();

function waitForResults(page: Page) {
  return page.waitForResponse(
    (response) =>
      response.url().includes('admin-ajax.php') &&
      response.url().includes('get_user_filtered_results'),
  );
}

test.describe('student results table', () => {
  test.skip(
    !resultsTablePath,
    'E2E_RESULTS_TABLE_PATH not set; skipping results table checks',
  );

  test.beforeEach(async ({ page }) => {
    const initialLoad = waitForResults(page);
    await page.goto(resultsTablePath as string);
    await initialLoad;
    await expect(page.locator('#user-results-table')).toBeVisible();
  });

  test('renders labelled filter, search, apply, message, and pagination controls', async ({
    page,
  }) => {
    await expect(page.locator('label[for="filter-exercise"]')).toHaveCount(1);
    await expect(page.locator('label[for="search-input"]')).toHaveCount(1);
    await expect(page.locator('label[for="current-page-selector"]')).toHaveCount(1);
    await expect(page.locator('#message-container')).toHaveCount(1);
    await expect(page.locator('#apply-filters')).toHaveAttribute('type', 'button');
    await expect(page.locator('#filter-exercise option').first()).toHaveText(
      'All exercises',
    );

    for (const control of ['.first-page', '.prev-page', '.next-page', '.last-page']) {
      await expect(page.locator(control)).toHaveAttribute('type', 'button');
    }
  });

  test('applies an exercise filter and a search without a page error', async ({ page }) => {
    const firstExercise = page.locator('#filter-exercise option').nth(1);
    const exerciseValue = await firstExercise.getAttribute('value');
    test.skip(!exerciseValue, 'results table has no exercises to filter');

    const filteredLoad = waitForResults(page);
    await page.locator('#filter-exercise').selectOption(exerciseValue as string);
    await page.locator('#apply-filters').click();
    const filteredResponse = await filteredLoad;
    expect(filteredResponse.ok()).toBeTruthy();
    await expect(page.locator('#current-page-selector')).toHaveValue('1');

    const searchLoad = waitForResults(page);
    await page.locator('#search-input').fill('no-such-result-astcc-bug-007');
    await page.locator('#apply-filters').click();
    await searchLoad;
    await expect(page.locator('#current-page-selector')).toHaveValue('1');
  });

  test('ordinary no-results state keeps one page and disables navigation', async ({
    page,
  }) => {
    const searchLoad = waitForResults(page);
    await page.locator('#search-input').fill('no-such-result-astcc-bug-007');
    await page.locator('#apply-filters').click();
    await searchLoad;

    await expect(page.locator('#user-results-table tbody')).toContainText(
      'No results found',
    );
    await expect(page.locator('.displaying-num')).toHaveText('0 items');
    await expect(page.locator('.total-pages')).toHaveText('1');
    await expect(page.locator('#current-page-selector')).toHaveValue('1');
    await expect(page.locator('.first-page')).toBeDisabled();
    await expect(page.locator('.prev-page')).toBeDisabled();
    await expect(page.locator('.next-page')).toBeDisabled();
    await expect(page.locator('.last-page')).toBeDisabled();
  });
});
