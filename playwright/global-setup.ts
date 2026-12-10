import { chromium } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { assertFixtureUser, assertSafeBrowserEnvironment } from './helpers/safety';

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

export default async function globalSetup(): Promise<void> {
  assertSafeBrowserEnvironment();
  for (const user of [process.env.E2E_STUDENT_USER, process.env.E2E_ADMIN_USER]) {
    if (user) {
      assertFixtureUser(user);
    }
  }

  const baseURL = process.env.E2E_BASE_URL as string;

  if (process.env.E2E_RESET_SNAPSHOT === '1') {
    const projectDir = process.env.DDEV_PROJECT_DIR ?? path.join(process.env.HOME ?? '', 'Projects/kalbakrav.co.il');
    execFileSync(
      'newgrp',
      ['docker', '-c', `ddev snapshot restore ${process.env.E2E_SNAPSHOT_NAME ?? 'e2e-baseline'}`],
      { cwd: projectDir, stdio: 'inherit' },
    );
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
