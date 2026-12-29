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
  track(page)
  await page.goto('/sign-in')
  await page.getByLabel('Email, phone or username').fill(login)
  await page.getByLabel('Password').fill(PASSWORD)
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  // Wait until the app has moved on, so the next page opens signed in.
  await page.waitForURL((url) => !url.pathname.startsWith('/sign-in'))
  await settle(page)
}

const pending = new WeakMap<Page, Set<unknown>>()

/** Opens another page once the current one has finished loading. */
export async function go(page: Page, path: string) {
  await settle(page)
  await page.goto(path)
}

/** Starts counting the page's open requests (once per page). */
export function track(page: Page) {
  if (pending.has(page)) return
  const open = new Set<unknown>()
  pending.set(page, open)
  page.on('request', (r) => open.add(r))
  page.on('requestfinished', (r) => open.delete(r))
  page.on('requestfailed', (r) => open.delete(r))
}

/**
 * Waits until the page has had no open request for a short while. Leaving a page while it
 * still loads makes Firefox and WebKit log "aborted" errors, which would hide real ones.
 * (The app changes pages without a full reload, so the browser's own "network idle" is not enough.)
 */
export async function settle(page: Page) {
  track(page)
  const open = pending.get(page) ?? new Set()
  let quietSince = Date.now()
  const deadline = Date.now() + 15_000
  while (Date.now() < deadline) {
    if (open.size > 0) quietSince = Date.now()
    else if (Date.now() - quietSince >= 400) return
    await page.waitForTimeout(50)
  }
  throw new Error(`The page still had ${open.size} open request(s) after 15 s.`)
}

/**
 * The page never scrolls sideways (phones and tablets included). When it does, the message names
 * the elements that stick out past the right edge, deepest first, so the cause is easy to find.
 */
export async function fitsScreen(page: Page) {
  await settle(page)
  // The real screen width: on phones the page's own width grows with content that is too wide.
  const screen = page.viewportSize()?.width ?? 0
  const result = await page.evaluate((screenWidth) => {
    const width = screenWidth || window.innerWidth
    const out: string[] = []
    for (const el of Array.from(document.body.querySelectorAll('*'))) {
      const box = el.getBoundingClientRect()
      if (box.width === 0 || box.right <= width + 1) continue
      // Inside a box that scrolls or clips sideways: it does not widen the page.
      let clipped = false
      for (
        let up = el.parentElement;
        up && up !== document.body;
        up = up.parentElement
      ) {
        if (getComputedStyle(up).overflowX !== 'visible') {
          clipped = true
          break
        }
      }
      if (clipped) continue
      // Only the deepest: an element whose children all fit is the one that sticks out.
      const child = Array.from(el.children).some(
        (c) => c.getBoundingClientRect().right > width + 1
      )
      if (child) continue
      const cls = typeof el.className === 'string' ? el.className : ''
      out.push(
        `${el.tagName.toLowerCase()}.${cls.split(' ').slice(0, 6).join('.')} right=${Math.round(box.right)}`
      )
      if (out.length === 5) break
    }
    const overflow = () => document.documentElement.scrollWidth - width
    // Nothing found by its box: hide parts of the page one by one, going deeper into the part
    // whose hiding removes the overflow, and name the deepest such part.
    if (out.length === 0 && overflow() > 1) {
      let node: Element = document.body
      for (let depth = 0; depth < 40; depth++) {
        let culprit: Element | null = null
        for (const child of Array.from(node.children)) {
          if (!(child instanceof HTMLElement)) continue
          const before = child.style.display
          child.style.display = 'none'
          const fixed = overflow() <= 1
          child.style.display = before
          if (fixed) {
            culprit = child
            break
          }
        }
        if (!culprit) break
        node = culprit
      }
      if (node !== document.body) {
        const cls = typeof node.className === 'string' ? node.className : ''
        const box = node.getBoundingClientRect()
        out.push(
          `hidden test: ${node.tagName.toLowerCase()}.${cls.split(' ').slice(0, 8).join('.')} ` +
            `left=${Math.round(box.left)} width=${Math.round(box.width)} ` +
            `text="${(node.textContent ?? '').trim().slice(0, 60)}"`
        )
      }
    }
    return { overflow: overflow(), out }
  }, screen)
  expect(
    result.overflow,
    `page wider than the screen; sticking out: ${result.out.join(' | ') || 'nothing found'}`
  ).toBeLessThanOrEqual(1)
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

/**
 * The demo's school years follow today's date (database/seeders/Demo/DemoYear.php): written for
 * 2026/2027, they move on by a year every 11 September from 2027. Offset 0 = this year, -1 = last.
 */
export function demoYearStart(offset = 0, now = new Date()): number {
  const y = now.getFullYear()
  const md = `${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
  return (md >= '09-11' ? y : y - 1) + offset
}

/** "2025/2026"-style name of a demo school year (Sunrise, the skills centre). */
export function demoYearName(offset = 0): string {
  const start = demoYearStart(offset)
  return `${start}/${start + 1}`
}

/** "2019 E.C."-style name of a demo year at Hope Primary (Ethiopian calendar). */
export function demoEthiopianYearName(offset = 0): string {
  return `${demoYearStart(offset) - 7} E.C.`
}
