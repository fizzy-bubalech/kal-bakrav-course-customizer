import { defineConfig, devices } from '@playwright/test';

/**
 * E2E configuration.
 *
 * Required environment (see playwright/.env.example):
 *   E2E_BASE_URL       staging URL
 *   E2E_STUDENT_USER   dedicated student account, never a real learner
 *   E2E_STUDENT_PASS
 *   E2E_ADMIN_USER     administrator account
 *   E2E_ADMIN_PASS
 *   E2E_QUIZ_PATH      path portion of a quiz page, e.g. /quiz/manual-test/
 *   E2E_RESULTS_TABLE_PATH  page containing the [user_results_table] shortcode
 *   E2E_EXERCISE_ID    exercise_id used by the admin edit spec
 *   E2E_REPORT_EXERCISES  comma separated exercise IDs for the report spec
 */

const baseURL = process.env.E2E_BASE_URL ?? 'https://kalbakrav-co-il.ddev.site';

export default defineConfig({
  testDir: './playwright/tests',
  fullyParallel: false,
  workers: 1,
  retries: process.env.CI ? 1 : 0,
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
  timeout: 90_000,
  expect: { timeout: 10_000 },
  globalSetup: './playwright/global-setup.ts',
  use: {
    baseURL,
    locale: 'he-IL',
    ignoreHTTPSErrors: true,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
  },
  projects: [
    {
      name: 'student-desktop',
      use: {
        ...devices['Desktop Chrome'],
        storageState: 'playwright/.auth/student.json',
      },
      testMatch: /student\/.*\.spec\.ts/,
    },
    {
      name: 'student-mobile',
      use: {
        ...devices['Pixel 7'],
        storageState: 'playwright/.auth/student.json',
      },
      testMatch: /student\/.*\.spec\.ts/,
    },
    {
      name: 'admin',
      use: {
        ...devices['Desktop Chrome'],
        storageState: 'playwright/.auth/admin.json',
      },
      testMatch: /admin\/.*\.spec\.ts/,
    },
  ],
});
