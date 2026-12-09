import { chromium, type FullConfig } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

/**
 * Logs in through the real WordPress form once per role and stores the session.
 *
 * Credentials come from the environment. When they are missing the auth files are
 * not written and the specs skip themselves, so a bare checkout stays green.
 */

const authDir = path.join('playwright', '.auth');

async function login(
  baseURL: string,
  user: string | undefined,
  pass: string | undefined,
  file: string,
): Promise<void> {
  if (!user || !pass) {
    console.warn(`[e2e] skipping ${file}: credentials not set`);
    return;
  }

  const browser = await chromium.launch();
  const context = await browser.newContext({ baseURL, ignoreHTTPSErrors: true });
  const page = await context.newPage();

  await page.goto('/wp-login.php');
  await page.fill('#user_login', user);
  await page.fill('#user_pass', pass);
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);

  const landed = new URL(page.url());
  const stillOnLogin = landed.pathname.endsWith('/wp-login.php') &&
    landed.searchParams.get('action') !== 'confirm_admin_email';

  if (stillOnLogin) {
    throw new Error(`[e2e] login failed for ${user}. URL: ${page.url()}`);
  }

  await context.storageState({ path: file });
  await browser.close();
}

export default async function globalSetup(config: FullConfig): Promise<void> {
  const baseURL = process.env.E2E_BASE_URL ?? config.use?.baseURL;
  if (!baseURL) {
    throw new Error('[e2e] E2E_BASE_URL is required');
  }

  fs.mkdirSync(authDir, { recursive: true });

  await login(
    baseURL,
    process.env.E2E_STUDENT_USER,
    process.env.E2E_STUDENT_PASS,
    path.join(authDir, 'student.json'),
  );

  await login(
    baseURL,
    process.env.E2E_ADMIN_USER,
    process.env.E2E_ADMIN_PASS,
    path.join(authDir, 'admin.json'),
  );
}
