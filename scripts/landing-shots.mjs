// Takes the landing page screenshots from the demo data (run: node scripts/landing-shots.mjs [base-url]).
// Saves PNGs in storage/app/landing-shots; `php scripts/landing-images.php` turns them into WebP in public/landing.
import { chromium } from 'playwright'
import { mkdirSync } from 'node:fs'

const base = process.argv[2] ?? 'http://127.0.0.1:8123'
const out = 'storage/app/landing-shots'
mkdirSync(out, { recursive: true })

const shots = [
  // name, login, path, viewport, scheme
  ['dashboard', 'demo.owner', '/', { width: 1280, height: 800 }, 'light'],
  ['dashboard-dark', 'demo.owner', '/', { width: 1280, height: 800 }, 'dark'],
  // The last school day before today, so the sheet is never a weekend.
  ['attendance', 'demo.teacher1', '/attendance', { width: 390, height: 844 }, 'light', schoolDay],
  ['portal', 'demo.parent', '/portal', { width: 390, height: 844 }, 'light'],
  ['student', 'demo.student', '/portal/me', { width: 390, height: 844 }, 'light'],
  ['marks', 'demo.teacher1', '/exams', { width: 1280, height: 800 }, 'light', 'Mathematics'],
  ['money', 'demo.accountant', '/', { width: 1280, height: 800 }, 'light'],
]

/** Moves the day picker back to the last weekday. */
async function schoolDay(page) {
  const day = new Date()
  do day.setDate(day.getDate() - 1)
  while (day.getDay() === 0 || day.getDay() === 6)
  const picker = page.getByRole('combobox').nth(1)
  await picker.click()
  await page.getByRole('option', { name: String(day.getDate()), exact: true }).click()
}

const browser = await chromium.launch()
for (const [name, login, path, viewport, scheme, open] of shots) {
  const context = await browser.newContext({ viewport, colorScheme: scheme, deviceScaleFactor: 2, baseURL: base })
  const page = await context.newPage()
  await page.goto('/sign-in')
  await page.getByLabel('Email, phone or username').fill(login)
  await page.getByLabel('Password').fill('demo-password')
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  await page.waitForURL((url) => !url.pathname.startsWith('/sign-in'))
  await page.goto(path)
  await page.waitForLoadState('networkidle')
  // Some shots open the first card first (e.g. the marks grid).
  if (typeof open === 'function') {
    await open(page)
    await page.waitForLoadState('networkidle')
  } else if (open) {
    await page.getByText(open).first().click()
    await page.waitForLoadState('networkidle')
  }
  await page.waitForTimeout(800)
  await page.screenshot({ path: `${out}/${name}.png` })
  await context.close()
  console.log('saved', name)
}
await browser.close()
