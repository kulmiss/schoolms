import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

const statuses = [
  {
    id: 'st-p',
    key: 'present',
    name: 'Present',
    code: 'P',
    color: 'green',
    counts_as: 'present',
    is_active: true,
  },
  {
    id: 'st-a',
    key: 'absent',
    name: 'Absent',
    code: 'A',
    color: 'red',
    counts_as: 'absent',
    is_active: true,
  },
  {
    id: 'st-l',
    key: 'late',
    name: 'Late',
    code: 'L',
    color: 'amber',
    counts_as: 'late',
    is_active: true,
  },
  {
    id: 'st-e',
    key: 'excused',
    name: 'Excused',
    code: 'E',
    color: 'blue',
    counts_as: 'excused',
    is_active: true,
  },
]

const students = [
  {
    id: 's1',
    name: 'Amina Otieno',
    number: 'HS-2026-0001',
    photo: null,
    mark: null,
  },
  {
    id: 's2',
    name: 'Brian Otieno',
    number: 'HS-2026-0002',
    photo: null,
    mark: null,
  },
]

type Call = { path: string; method: string; body: Record<string, unknown> }

interface Options {
  mode?: 'daily' | 'period'
  closed?: string | null
  holiday?: string | null
  locked?: string | null
  manage?: boolean
  modules?: string[]
}

function setup(o: Options = {}) {
  const base = me()
  const person = {
    ...base,
    modules: o.modules ?? ['attendance', 'timetable', 'students'],
    access: o.manage
      ? base.access
      : {
          ...base.access,
          is_owner: false,
          permissions: ['attendance.view', 'attendance.take', 'timetable.view'],
        },
  }
  const calls: Call[] = []
  let taken: {
    at: string
    changed_at: string
    counts: Record<string, number>
  } | null = null
  let saved: Record<string, string> = {}

  mockApi((path, init) => {
    const method = init.method ?? 'GET'
    const body = init.body
      ? (JSON.parse(String(init.body)) as Record<string, unknown>)
      : {}
    calls.push({ path, method, body })
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/attendance/sections')
      return {
        status: 200,
        body: {
          mode: o.mode ?? 'daily',
          today: '2026-09-08',
          data: [{ id: 'sec1', label: 'Grade 1 A' }],
        },
      }
    if (path.startsWith('/timetable/day'))
      return {
        status: 200,
        body: {
          closed: null,
          lessons: [
            {
              id: 'les1',
              period: { name: 'P1', starts_at: '08:00', ends_at: '08:40' },
              subject: { name: 'Mathematics' },
            },
          ],
        },
      }
    if (path === '/attendance/sheet' && method === 'PUT') {
      const marks = body.marks as { student: string; status: string }[]
      saved = Object.fromEntries(marks.map((m) => [m.student, m.status]))
      taken = {
        at: '2026-09-08T07:10:00Z',
        changed_at: '2026-09-08T07:10:00Z',
        counts: { present: 1, absent: 1, late: 0, excused: 0 },
      }
    }
    if (path.startsWith('/attendance/sheet'))
      return {
        status: 200,
        body: {
          mode: o.mode ?? 'daily',
          date: '2026-09-08',
          today: '2026-09-08',
          closed: o.closed ?? null,
          holiday: o.holiday ?? null,
          locked: o.locked ?? null,
          section: { id: 'sec1', label: 'Grade 1 A' },
          lesson: null,
          taken,
          statuses,
          students: o.closed
            ? []
            : students.map((s) => ({
                ...s,
                mark: saved[s.id] ? { status: saved[s.id], note: null } : null,
              })),
        },
      }
    if (path === '/attendance/statuses' && method === 'GET')
      return { status: 200, body: { mode: o.mode ?? 'daily', data: statuses } }
    if (path === '/attendance/statuses')
      return { status: 201, body: statuses[0] }
    return { status: 200, body: { data: [] } }
  })
  return calls
}

describe('attendance', () => {
  it('starts everyone as present, saves the taps once and shows it saved', async () => {
    const calls = setup()
    renderApp('/attendance')
    expect(await screen.findByText('Amina Otieno')).toBeInTheDocument()
    expect(screen.getByText(/Not saved yet/)).toBeInTheDocument()
    const brian = screen.getByRole('radiogroup', {
      name: 'Mark for Brian Otieno',
    })
    expect(
      within(brian).getByRole('radio', { name: 'Present' })
    ).toHaveAttribute('aria-checked', 'true')

    await userEvent.click(within(brian).getByRole('radio', { name: 'Absent' }))
    expect(
      screen.getByText(/1 present · 1 absent · 0 late · 0 excused/)
    ).toBeInTheDocument()
    await userEvent.click(
      screen.getByRole('button', { name: 'Save attendance' })
    )

    expect(await screen.findByText('Attendance saved.')).toBeInTheDocument()
    const put = calls.filter((c) => c.method === 'PUT')
    expect(put).toHaveLength(1)
    expect(put[0]?.body).toMatchObject({
      section: 'sec1',
      date: '2026-09-08',
      marks: [
        { student: 's1', status: 'st-p', note: null },
        { student: 's2', status: 'st-a', note: null },
      ],
    })
    expect(put[0]?.body.client_id).toMatch(/^[0-9a-f-]{36}$/)
    expect(await screen.findByText(/Saved /)).toBeInTheDocument()
  })

  it('marks everyone present in one tap and keeps a note', async () => {
    const calls = setup()
    renderApp('/attendance')
    const amina = await screen.findByRole('radiogroup', {
      name: 'Mark for Amina Otieno',
    })
    await userEvent.click(within(amina).getByRole('radio', { name: 'Late' }))
    await userEvent.click(
      screen.getAllByRole('button', {
        name: 'Note for Amina Otieno',
      })[0] as HTMLElement
    )
    await userEvent.type(
      screen.getByRole('textbox', { name: 'Note for Amina Otieno' }),
      'Bus was late'
    )
    await userEvent.click(
      screen.getByRole('button', { name: 'Mark everyone present' })
    )
    expect(
      within(amina).getByRole('radio', { name: 'Present' })
    ).toHaveAttribute('aria-checked', 'true')
    await userEvent.click(
      screen.getByRole('button', { name: 'Save attendance' })
    )
    await waitFor(() =>
      expect(calls.some((c) => c.method === 'PUT')).toBe(true)
    )
    expect(calls.find((c) => c.method === 'PUT')?.body.marks).toEqual([
      { student: 's1', status: 'st-p', note: 'Bus was late' },
      { student: 's2', status: 'st-p', note: null },
    ])
  })

  it('says why a day is closed', async () => {
    setup({ closed: 'holiday', holiday: 'Founders day' })
    renderApp('/attendance')
    expect(
      await screen.findByText('Holiday: Founders day. No attendance.')
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Save attendance' })
    ).not.toBeInTheDocument()
  })

  it('shows a locked list without letting it change', async () => {
    setup({ locked: 'only_today' })
    renderApp('/attendance')
    expect(
      await screen.findByText(
        'Only the office can change attendance after the day.'
      )
    ).toBeInTheDocument()
    expect(screen.getAllByRole('radio', { name: 'Absent' })[0]).toBeDisabled()
    expect(
      screen.queryByRole('button', { name: 'Save attendance' })
    ).not.toBeInTheDocument()
  })

  it('asks for the lesson when attendance is taken per lesson', async () => {
    const calls = setup({ mode: 'period' })
    renderApp('/attendance')
    await userEvent.click(
      await screen.findByRole('combobox', { name: 'Lesson' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: '08:00–08:40 · Mathematics' })
    )
    expect(await screen.findByText('Amina Otieno')).toBeInTheDocument()
    expect(
      calls.some(
        (c) =>
          c.path ===
          '/attendance/sheet?section=sec1&date=2026-09-08&lesson=les1'
      )
    ).toBe(true)
  })

  it('lets the office add its own mark', async () => {
    const calls = setup({ manage: true })
    renderApp('/attendance')
    await userEvent.click(
      await screen.findByRole('tab', { name: 'Marks and settings' })
    )
    await userEvent.type(await screen.findByLabelText('Name'), 'Sick')
    await userEvent.type(screen.getByLabelText('Letter'), 'S')
    await userEvent.click(screen.getByRole('button', { name: 'Add mark' }))
    await waitFor(() =>
      expect(
        calls.find(
          (c) => c.path === '/attendance/statuses' && c.method === 'POST'
        )?.body
      ).toEqual({
        name: 'Sick',
        code: 'S',
        color: 'purple',
        counts_as: 'excused',
      })
    )
  })

  it('does not exist when the module is off', async () => {
    setup({ modules: ['students'] })
    renderApp('/attendance')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })
})
