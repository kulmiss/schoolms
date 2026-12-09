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
  },
  // Every engine, phone / tablet / desktop sizes, light and dark (brief §6).
  projects: [
    { name: 'chrome-desktop', use: { ...devices['Desktop Chrome'] } },
    {
      name: 'chrome-phone-dark',
      use: { ...devices['Pixel 7'], colorScheme: 'dark' },
    },
    // Samsung-size phone (narrow screen, high density).
    {
      name: 'samsung-phone',
      use: { ...devices['Galaxy S9+'] },
      testIgnore: /admin\.spec/,
    },
    {
      name: 'firefox-desktop-dark',
      use: { ...devices['Desktop Firefox'], colorScheme: 'dark' },
      // The 2-step test waits for a new code each run: two engines are enough for it.
      testIgnore: /admin\.spec/,
    },
    {
      name: 'webkit-tablet',
      use: { ...devices['iPad Mini'] },
      testIgnore: /admin\.spec/,
    },
    {
      name: 'webkit-phone',
      use: { ...devices['iPhone 13'] },
      testIgnore: /admin\.spec/,
    },
  ],
  webServer: {
    command: `php artisan serve --host=127.0.0.1 --port=${port}`,
    url: `http://127.0.0.1:${port}/up`,
    reuseExistingServer: !process.env.CI,
    timeout: 60_000,
  },
})
