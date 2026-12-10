export function fixtureUsers(): string[] {
  return (process.env.E2E_FIXTURE_USERS ?? 'e2e_student,e2e_admin')
    .split(',')
    .map((value) => value.trim())
    .filter(Boolean);
}

export function assertSafeBrowserEnvironment(): void {
  if (process.env.ASTCC_ALLOW_DESTRUCTIVE_TESTS !== '1') {
    throw new Error('[e2e safety] Set ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 for isolated staging tests.');
  }
  if (!['local', 'staging'].includes(process.env.WP_ENVIRONMENT_TYPE ?? '')) {
    throw new Error('[e2e safety] WP_ENVIRONMENT_TYPE must be local or staging.');
  }

  const baseURL = process.env.E2E_BASE_URL;
  if (!baseURL) {
    throw new Error('[e2e safety] E2E_BASE_URL must explicitly name the staging site.');
  }

  const hostname = new URL(baseURL).hostname;
  const allowedHosts = (process.env.ASTCC_TEST_ALLOWED_HOSTS ?? 'kalbakrav-co-il.ddev.site')
    .split(',')
    .map((value) => value.trim())
    .filter(Boolean);
  if (!allowedHosts.includes(hostname)) {
    throw new Error(`[e2e safety] Refusing to run against ${hostname}.`);
  }
}

export function assertFixtureUser(userLogin: string): void {
  if (!fixtureUsers().includes(userLogin)) {
    throw new Error(`[e2e safety] Refusing to mutate non-fixture user: ${userLogin}`);
  }
}

export function assertSafeDestructiveUser(userLogin: string): void {
  assertSafeBrowserEnvironment();
  assertFixtureUser(userLogin);
  if (process.env.E2E_STUDENT_USER !== userLogin) {
    throw new Error('[e2e safety] Destructive user must equal E2E_STUDENT_USER.');
  }
}
