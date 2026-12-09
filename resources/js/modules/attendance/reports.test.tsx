import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import './boot'

const totals = (present: number, absent: number, rate: number | null) => ({
  present,
  absent,
  late: 0,
  excused: 0,
  days: present + absent,
  rate,
})

function setup(
  calendar: 'gregorian' | 'ethiopian' = 'gregorian',
  manage = false
) {
  const base = me()
  const person = {
    ...base,
    school: { ...base.school, calendar, date_format: 'DD/MM/YYYY' },
    modules: ['attendance', 'students'],
    access: manage
      ? base.access
      : {
          ...base.access,
          is_owner: false,
          permissions: ['attendance.view', 'attendance.take', 'students.view'],
        },
  }
  const calls: string[] = []
  mockApi((path) => {
    calls.push(path)
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path.startsWith('/attendance/sections'))
      return {
        status: 200,
        body: {
          mode: 'daily',
          today: '2026-09-08',
          data: [{ id: 'sec1', label: 'Grade 1 A' }],
        },
      }
    if (path.startsWith('/attendance/month'))
      return {
        status: 200,
        body: {
          section: { id: 'sec1', label: 'Grade 1 A' },
          from: '2026-09-01',
          to: '2026-09-30',
          days: ['2026-09-01', '2026-09-02'],
          students: [
            {
              id: 's1',
              name: 'Amina Otieno',
              number: null,
              cells: {
                '2026-09-01': { kind: 'present', code: 'P', color: 'green' },
                '2026-09-02': { kind: 'absent', code: 'A', color: 'red' },
              },
              totals: totals(1, 1, 50),
            },
            {
              id: 's3',
              name: 'Chebet Otieno',
              number: null,
              cells: { '2026-09-01': 'out', '2026-09-02': null },
              totals: totals(0, 0, null),
            },
          ],
          day_totals: {},
        },
      }
    if (path.startsWith('/attendance/day'))
      return {
        status: 200,
        body: {
          date: '2026-09-08',
          mode: 'daily',
          open: true,
          data: [
            {
              section: { id: 'sec1', label: 'Grade 1 A' },
              class_teacher: 'Halima Noor',
              open: true,
              taken: false,
              counts: null,
              lessons: null,
            },
          ],
        },
      }
    if (path === '/students/s1')
      return {
        status: 200,
        body: {
          id: 's1',
          student_no: 'HS-2026-0001',
          first_name: 'Amina',
          middle_name: null,
          last_name: 'Otieno',
          name: 'Amina Otieno',
          gender: 'female',
          date_of_birth: '2019-03-02',
          status: 'active',
          admitted_on: '2026-09-01',
          left_on: null,
          left_reason: null,
          contact: { address: null, phone: null, email: null },
          national_id: null,
          can: {
            edit_contact: false,
            edit_identity: false,
            see_contact: true,
            see_identity: false,
            edit_medical: false,
            see_medical: false,
            edit_documents: false,
            see_documents: false,
            medical_alert_only: false,
          },
          photo: null,
          medical: null,
          documents: [],
          family: null,
          section: {
            id: 'sec1',
            name: 'Grade 1 A',
            branch: null,
            since: '2026-09-01',
          },
          enrollments: [],
          electives: [],
          electives_offered: [],
          guardians: [],
        },
      }
    // The "Take attendance" tab: a closed day keeps it short.
    if (path.startsWith('/attendance/sheet'))
      return {
        status: 200,
        body: {
          mode: 'daily',
          date: '2026-09-08',
          today: '2026-09-08',
          closed: 'weekend',
          holiday: null,
          locked: null,
          section: { id: 'sec1', label: 'Grade 1 A' },
          lesson: null,
          taken: null,
          statuses: [],
          students: [],
        },
      }
    if (path.startsWith('/attendance/students/s1'))
      return {
        status: 200,
        body: {
          years: [{ id: 'y1', name: '2026/2027' }],
          report: {
            year: { id: 'y1', name: '2026/2027' },
            totals: totals(1, 1, 50),
            terms: [{ name: 'Term 1', totals: totals(1, 1, 50) }],
            days: [
              {
                date: '2026-09-02',
                kind: 'absent',
                name: 'Absent',
                code: 'A',
                color: 'red',
                note: 'Sick',
              },
            ],
          },
        },
      }
    return { status: 200, body: { data: [] } }
  })
  return calls
}

describe('attendance reports', () => {
  it('shows a class month with marks, days not in class and the rate', async () => {
    const calls = setup()
    renderApp('/attendance')
    await userEvent.click(await screen.findByRole('tab', { name: 'Reports' }))
    expect(await screen.findByText('September 2026')).toBeInTheDocument()
    const table = await screen.findByRole('table', {
      name: 'Grade 1 A · September 2026',
    })
    const amina = within(table).getByRole('row', { name: /Amina Otieno/ })
    expect(
      within(amina).getByRole('img', { name: 'Absent' })
    ).toHaveTextContent('A')
    expect(within(amina).getByText('50')).toBeInTheDocument()
    const chebet = within(table).getByRole('row', { name: /Chebet Otieno/ })
    expect(
      within(chebet).getByRole('img', { name: 'Not in this class' })
    ).toBeInTheDocument()
    expect(
      within(chebet).getByRole('img', { name: 'Not taken' })
    ).toBeInTheDocument()
    expect(calls).toContain(
      '/attendance/month?section=sec1&from=2026-09-01&to=2026-09-30'
    )

    await userEvent.click(screen.getByRole('button', { name: 'Next month' }))
    await waitFor(() =>
      expect(calls).toContain(
        '/attendance/month?section=sec1&from=2026-10-01&to=2026-10-31'
      )
    )
    // Teachers do not see the school's day overview.
    expect(screen.queryByText('The school today')).not.toBeInTheDocument()
  })

  it('uses Ethiopian months in Ethiopian-calendar schools', async () => {
    const calls = setup('ethiopian')
    renderApp('/attendance')
    await userEvent.click(await screen.findByRole('tab', { name: 'Reports' }))
    // 8 Sep 2026 is in Pagume 2018 E.C. (6 Sep - 10 Sep 2026).
    await waitFor(() =>
      expect(calls).toContain(
        '/attendance/month?section=sec1&from=2026-09-06&to=2026-09-10'
      )
    )
    await userEvent.click(screen.getByRole('button', { name: 'Next month' }))
    await waitFor(() =>
      expect(calls).toContain(
        '/attendance/month?section=sec1&from=2026-09-11&to=2026-10-10'
      )
    )
  })

  it('shows the office which classes still have to take attendance', async () => {
    setup('gregorian', true)
    renderApp('/attendance')
    await userEvent.click(await screen.findByRole('tab', { name: 'Reports' }))
    expect(await screen.findByText('The school today')).toBeInTheDocument()
    const row = await screen.findByRole('row', { name: /Halima Noor/ })
    expect(within(row).getByText('To do')).toBeInTheDocument()
  })

  it('adds an attendance tab to the student profile', async () => {
    setup()
    renderApp('/students/s1')
    await userEvent.click(
      await screen.findByRole('tab', { name: 'Attendance' })
    )
    expect(await screen.findAllByText(/50% attendance/)).toHaveLength(2)
    expect(screen.getByText('Sick')).toBeInTheDocument()
    expect(screen.getByText(/Term 1:/)).toBeInTheDocument()
  })
})
