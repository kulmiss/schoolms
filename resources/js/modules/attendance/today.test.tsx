import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor } from '@testing-library/react'
import { describe, expect, it } from 'vitest'

const SEC = '01aaaaaaaaaaaaaaaaaaaaaaaa'
const SEC_B = '01bbbbbbbbbbbbbbbbbbbbbbbb'
const LESSON = '01cccccccccccccccccccccccc'
const COVER = '01dddddddddddddddddddddddd'
const GONE = '01eeeeeeeeeeeeeeeeeeeeeeee'

function teacher() {
  const base = me()
  return {
    ...base,
    school: {
      ...base.school,
      calendar: 'gregorian',
      date_format: 'DD/MM/YYYY',
    },
    modules: ['attendance', 'timetable'],
    access: {
      ...base.access,
      is_owner: false,
      permissions: ['attendance.view', 'attendance.take', 'timetable.view'],
    },
  }
}

function setup(today: Record<string, unknown>) {
  const person = teacher()
  const calls: string[] = []
  mockApi((path) => {
    calls.push(path)
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/attendance/today') return { status: 200, body: today }
    if (path === '/attendance/sections')
      return {
        status: 200,
        body: {
          mode: 'period',
          today: '2026-09-08',
          data: [
            { id: SEC, label: 'Grade 1 A' },
            { id: SEC_B, label: 'Grade 1 B' },
          ],
        },
      }
    if (path.startsWith('/timetable/day'))
      return {
        status: 200,
        body: {
          closed: null,
          lessons: [
            {
              id: LESSON,
              period: { name: 'P2', starts_at: '08:40', ends_at: '09:20' },
              subject: { name: 'Mathematics' },
            },
          ],
        },
      }
    if (path.startsWith('/attendance/sheet'))
      return {
        status: 200,
        body: {
          mode: 'period',
          date: '2026-09-08',
          today: '2026-09-08',
          closed: null,
          holiday: null,
          locked: null,
          section: { id: SEC_B, label: 'Grade 1 B' },
          lesson: null,
          taken: null,
          statuses: [
            {
              id: 'st-p',
              key: 'present',
              name: 'Present',
              code: 'P',
              color: 'green',
              counts_as: 'present',
              is_active: true,
            },
          ],
          students: [
            {
              id: 's1',
              name: 'Amina Otieno',
              number: null,
              photo: null,
              mark: null,
            },
          ],
        },
      }
    return { status: 200, body: { data: [] } }
  })
  return calls
}

const lesson = (
  id: string,
  starts: string,
  state: string,
  extra: Record<string, unknown> = {}
) => ({
  id,
  starts_at: starts,
  ends_at: '09:20',
  period: 'P',
  subject: 'Mathematics',
  section: { id: SEC_B, label: 'Grade 1 B' },
  state,
  covered_by: null,
  attendance: false,
  taken: null,
  ...extra,
})

describe('today', () => {
  it('lists the class to take and the lessons, with one tap to each list', async () => {
    setup({
      date: '2026-09-08',
      mode: 'period',
      closed: null,
      holiday: null,
      classes: [
        {
          section: { id: SEC, label: 'Grade 1 A' },
          taken: {
            done: true,
            counts: { present: 28, absent: 2, late: 1, excused: 0 },
          },
        },
      ],
      lessons: [
        lesson(GONE, '08:00', 'covered', { covered_by: 'Peter Otieno' }),
        lesson(LESSON, '08:40', 'own', {
          attendance: true,
          taken: { done: false, counts: null },
        }),
        lesson(COVER, '09:20', 'covering', {
          attendance: true,
          taken: { done: false, counts: null },
        }),
      ],
    })
    renderApp('/today')
    expect(
      await screen.findByRole('heading', { name: 'Today' })
    ).toBeInTheDocument()
    expect(await screen.findByText('08/09/2026')).toBeInTheDocument()
    expect(
      screen.getByText('28 present · 2 absent · 1 late')
    ).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'See or change' })).toHaveAttribute(
      'href',
      `/attendance?section=${SEC}&date=2026-09-08`
    )
    expect(screen.getByText('Covered by Peter Otieno')).toBeInTheDocument()
    expect(screen.getByText('You cover this lesson')).toBeInTheDocument()
    const take = screen.getAllByRole('link', { name: 'Take attendance' })
    expect(take.map((a) => a.getAttribute('href'))).toEqual([
      `/attendance?section=${SEC_B}&lesson=${LESSON}&date=2026-09-08`,
      `/attendance?section=${SEC_B}&lesson=${COVER}&date=2026-09-08`,
    ])
  })

  it('says why the school is closed', async () => {
    setup({
      date: '2026-09-08',
      mode: 'daily',
      closed: 'holiday',
      holiday: 'Founders day',
      classes: [],
      lessons: [],
    })
    renderApp('/today')
    expect(
      await screen.findByText('Holiday: Founders day. Enjoy the day.')
    ).toBeInTheDocument()
  })

  it('opens attendance on the class and lesson from the link', async () => {
    const calls = setup({})
    renderApp(`/attendance?section=${SEC_B}&lesson=${LESSON}&date=2026-09-08`)
    expect(await screen.findByText('Amina Otieno')).toBeInTheDocument()
    await waitFor(() =>
      expect(calls).toContain(
        `/attendance/sheet?section=${SEC_B}&date=2026-09-08&lesson=${LESSON}`
      )
    )
  })
})
