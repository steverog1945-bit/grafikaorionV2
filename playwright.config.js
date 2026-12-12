import { defineConfig, devices } from '@playwright/test';

/**
 * Smoke test browser untuk staging.
 *
 * Server staging harus sudah berjalan dan database-nya berisi fixture
 * sintetis (StagingFixtureSeeder: admin/admin123). Arahkan base URL lewat
 * PW_BASE_URL bila port berbeda:
 *
 *   PW_BASE_URL=http://127.0.0.1:8904 npx playwright test
 */
export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 30000,
    reporter: [['list']],
    use: {
        baseURL: process.env.PW_BASE_URL || 'http://127.0.0.1:8000',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
    ],
});
