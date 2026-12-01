import { defineConfig, devices } from '@playwright/test'

const port = Number(process.env.BROWSER_TEST_PORT ?? 8123)

/**
 * Real-browser tests against the built app and the demo school.
 * Prepare first: `npm run build && php artisan migrate:fresh --seed` (APP_ENV=local).
 * APP_URL must be http://127.0.0.1:8123 (sign-in cookies are tied to it).
 */
export default defineConfig({
  testDir: 'tests/browser',
  fullyParallel: false,
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: 0,
  reporter: process.env.CI ? 'github' : 'list',
  use: {
    baseURL: `http://127.0.0.1:${port}`,
    trace: 'retain-on-failure',
    launchOptions: {
      // Use an installed Chrome when given (machines without Playwright's own browser download).
      executablePath: process.env.BROWSER_TEST_CHROME || undefined,
    },
  },
  projects: [
    { name: 'desktop', use: { ...devices['Desktop Chrome'] } },
    { name: 'phone', use: { ...devices['Pixel 7'] } },
  ],
  webServer: {
    command: `php artisan serve --host=127.0.0.1 --port=${port}`,
    url: `http://127.0.0.1:${port}/up`,
    reuseExistingServer: !process.env.CI,
    timeout: 60_000,
  },
})
