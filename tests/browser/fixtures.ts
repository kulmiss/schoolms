import { type Page, expect, test as base } from '@playwright/test'
import { createHmac } from 'node:crypto'
import { existsSync, readFileSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'

export const PASSWORD = 'demo-password'

/** Every test fails if the page logs an error to the console. */
export const test = base.extend<{ consoleErrors: string[] }>({
  consoleErrors: async ({ page }, provide) => {
    const errors: string[] = []
    page.on('console', (m) => {
      if (m.type() === 'error') errors.push(m.text())
    })
    page.on('pageerror', (e) => errors.push(e.message))
    await provide(errors)
    expect(errors, 'console errors').toEqual([])
  },
})

export { expect }

export async function signIn(page: Page, login: string) {
  await page.goto('/sign-in')
  await page.getByLabel('Email, phone or username').fill(login)
  await page.getByLabel('Password').fill(PASSWORD)
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  // Wait until the app has moved on, so the next page opens signed in.
  await page.waitForURL((url) => !url.pathname.startsWith('/sign-in'))
}

// Shared by all test processes: the server refuses the same code twice (replay protection).
const STEP_FILE = join(tmpdir(), 'schoolms-browser-totp-step')

/** A 2-step code that no earlier test used: waits for the next 30-second step when needed. */
export async function freshTotp(secret: string): Promise<string> {
  const lastStep = existsSync(STEP_FILE)
    ? Number(readFileSync(STEP_FILE, 'utf8'))
    : 0
  let step = Math.floor(Date.now() / 30_000)
  while (step <= lastStep) {
    await new Promise((r) => setTimeout(r, 1000))
    step = Math.floor(Date.now() / 30_000)
  }
  writeFileSync(STEP_FILE, String(step))
  return totp(secret, step * 30_000)
}

/** The sidebar is a slide-in sheet on phones: open it first there. */
export async function openMenu(page: Page) {
  const toggle = page
    .getByRole('button', { name: 'Show or hide the menu' })
    .first()
  if ((page.viewportSize()?.width ?? 1280) < 768) await toggle.click()
}

/** RFC 6238 code (30 s, SHA-1, 6 digits) for the demo Super Admin's test key. */
export function totp(secret: string, now = Date.now()): string {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
  let bits = ''
  for (const c of secret)
    bits += alphabet.indexOf(c).toString(2).padStart(5, '0')
  const key = Buffer.from(bits.match(/.{8}/g)?.map((b) => parseInt(b, 2)) ?? [])
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(now / 30_000)))
  const hmac = createHmac('sha1', key).update(counter).digest()
  const offset = (hmac[hmac.length - 1] ?? 0) & 0xf
  const code = (hmac.readUInt32BE(offset) & 0x7fffffff) % 1_000_000
  return String(code).padStart(6, '0')
}
