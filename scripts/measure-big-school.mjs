// Times the busiest screens on the big test school (php artisan demo:big-school).
// Local only. Usage: node scripts/measure-big-school.mjs http://127.0.0.1:8123
import { request } from '@playwright/test'

const base = process.argv[2] ?? 'http://127.0.0.1:8123'
const RUNS = 7

async function signIn(login) {
  const api = await request.newContext({
    baseURL: base,
    extraHTTPHeaders: {
      Accept: 'application/json',
      Referer: base,
      Origin: base,
    },
  })
  await api.get('/sanctum/csrf-cookie')
  const xsrf = async () =>
    decodeURIComponent(
      (await api.storageState()).cookies.find((c) => c.name === 'XSRF-TOKEN')
        ?.value ?? ''
    )
  const res = await api.post('/api/v1/auth/login', {
    data: { login, password: 'demo-password' },
    headers: { 'X-XSRF-TOKEN': await xsrf() },
  })
  if (!res.ok())
    throw new Error(
      `sign-in failed for ${login}: ${res.status()} ${await res.text()}`
    )
  const me = await (await api.get('/api/v1/auth/session')).json()
  const school = me.me.schools.find((s) => s.code === 'BIG')
  const headers = async () => ({
    'X-School': school.id,
    'X-XSRF-TOKEN': await xsrf(),
  })
  return {
    get: async (path) => api.get(path, { headers: await headers() }),
    put: async (path, data) =>
      api.put(path, { data, headers: await headers() }),
  }
}

/** Runs a call several times; the first run warms up and is not counted. Returns the median in ms. */
async function time(label, call) {
  const times = []
  let size = 0
  for (let i = 0; i <= RUNS; i++) {
    const start = performance.now()
    const res = await call(i)
    const body = await res.body()
    const ms = performance.now() - start
    if (!res.ok())
      throw new Error(
        `${label}: ${res.status()} ${body.toString().slice(0, 300)}`
      )
    size = body.length
    if (i > 0) times.push(ms)
  }
  times.sort((a, b) => a - b)
  const row = {
    label,
    median: Math.round(times[Math.floor(times.length / 2)]),
    worst: Math.round(times.at(-1)),
    kb: Math.round(size / 1024),
  }
  console.log(
    `${row.label.padEnd(44)} ${String(row.median).padStart(5)} ms   worst ${String(row.worst).padStart(5)} ms   ${String(row.kb).padStart(5)} KB`
  )
  return row
}

const owner = await signIn('demo.big.owner')
const teacher = await signIn('demo.big.teacher')

const sections = (await (await owner.get('/api/v1/attendance/sections')).json())
  .data
const today = (await (await owner.get('/api/v1/attendance/day')).json()).date
const first = sections[0].id
const sheet = await (
  await owner.get(`/api/v1/attendance/sheet?section=${first}&date=${today}`)
).json()
const statuses = sheet.statuses.map((s) => s.id)
const student = sheet.students[0].id
const monthStart = today.slice(0, 8) + '01'
const prev = new Date(`${monthStart}T00:00:00Z`)
prev.setUTCMonth(prev.getUTCMonth() - 1)
const from = prev.toISOString().slice(0, 10)
const last = new Date(`${monthStart}T00:00:00Z`)
last.setUTCDate(0)
const to = last.toISOString().slice(0, 10)

console.log(`Big school: ${sections.length} classes, today ${today}\n`)

await time('Sign-in check (session)', () => owner.get('/api/v1/auth/session'))
await time('Classes to take (sections)', () =>
  owner.get(`/api/v1/attendance/sections?date=${today}`)
)
await time('Open a class list (40 students)', () =>
  owner.get(`/api/v1/attendance/sheet?section=${first}&date=${today}`)
)
await time('Save a class list (40 marks)', (i) =>
  owner.put(`/api/v1/attendance/sheet?section=${first}&date=${today}`, {
    marks: sheet.students.map((s, n) => ({
      student: s.id,
      status: statuses[(n + i) % 2],
    })),
  })
)
await time('Teacher: Today page', () => teacher.get('/api/v1/attendance/today'))
await time('Class month report (one month)', () =>
  owner.get(`/api/v1/attendance/month?section=${first}&from=${from}&to=${to}`)
)
await time('Student year report', () =>
  owner.get(`/api/v1/attendance/students/${student}`)
)
await time(`Whole school, one day (${sections.length} classes)`, () =>
  owner.get(`/api/v1/attendance/day?date=${today}`)
)
await time('Students list, first page', () => owner.get('/api/v1/students'))
await time('Students search by name', () =>
  owner.get('/api/v1/students?search=Student%209999')
)

// Fees and finance (Phase 5).
const found = (
  await (await owner.get('/api/v1/fees/students?q=BIG-09999')).json()
).data
const account = found[0].id
await time('Fees: find a student', () =>
  owner.get('/api/v1/fees/students?q=BIG-09999')
)
await time('Fees: one student account', () =>
  owner.get(`/api/v1/fees/students/${account}`)
)
await time('Fees: debtors, first page', () => owner.get('/api/v1/fees/debtors'))
await time('Fees: debtors, only overdue, page 50', () =>
  owner.get('/api/v1/fees/debtors?overdue=1&page=50')
)
await time('Fees: debtors file (CSV, everyone)', () =>
  owner.get('/api/v1/fees/debtors.csv')
)
await time('Fees: collected vs owed (year)', () =>
  owner.get('/api/v1/fees/collection')
)
await time('Fees: reminders due today', () =>
  owner.get('/api/v1/fees/reminders')
)
await time("Fees: cashier's day", () => owner.get('/api/v1/fees/closing'))
await time('Fees: closings, this month', () =>
  owner.get('/api/v1/fees/closings')
)
await time('Expenses: income vs expenses (12 months)', () =>
  owner.get('/api/v1/finance/report')
)
