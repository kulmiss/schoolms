import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

const widgets = [
  {
    key: 'core.insights',
    kind: 'list',
    title: 'dashboard.insights',
    rows: [
      {
        label: 'attendance.insight.lowSchool',
        params: { count: 1, percent: 80 },
        tone: 'bad',
        link: '/attendance',
      },
      {
        label: 'exams.insight.dropping',
        params: { count: 2, subject: 'Mathematics', exam: 'CAT 1' },
        tone: 'warn',
      },
    ],
  },
  {
    key: 'attendance.today',
    kind: 'stats',
    title: 'attendance.dash.today',
    closed: false,
    items: [
      {
        label: 'attendance.dash.taken',
        value: 3,
        of: 5,
        unit: 'count',
        link: '/attendance',
      },
      { label: 'attendance.dash.rate', value: 91.5, unit: 'percent' },
      { label: 'attendance.dash.absent', value: 4, unit: 'count', tone: 'bad' },
      { label: 'attendance.dash.late', value: null, unit: 'percent' },
    ],
  },
  {
    key: 'attendance.trend',
    kind: 'line',
    title: 'attendance.dash.trendSchool',
    unit: 'percent',
    label_type: 'day',
    labels: ['2026-09-11', '2026-09-14', '2026-09-15'],
    series: [
      { key: 'rate', label: 'attendance.dash.rate', values: [50, null, 66.7] },
    ],
    link: '/attendance',
  },
  {
    key: 'fees.classes',
    kind: 'bar',
    title: 'fees.dash.byClass',
    unit: 'money',
    label_type: 'text',
    stacked: true,
    labels: ['Grade 1', 'Grade 2'],
    series: [
      { key: 'collected', label: 'fees.dash.collected', values: [2030050, 0] },
      { key: 'owed', label: 'fees.dash.owed', values: [100, 500000] },
    ],
  },
  {
    key: 'exams.results',
    kind: 'bar',
    title: 'exams.dash.byClass',
    subtitle: 'CAT 1',
    unit: 'percent',
    label_type: 'text',
    labels: ['Grade 1'],
    series: [{ key: 'average', label: 'exams.dash.average', values: [58.3] }],
    link: '/exams',
  },
  {
    key: 'fees.months',
    kind: 'bar',
    title: 'fees.dash.months',
    unit: 'money',
    label_type: 'month',
    labels: ['2026-09', '2026-10'],
    series: [
      { key: 'received', label: 'fees.dash.received', values: [0, 2030050] },
      { key: 'given_back', label: 'fees.dash.givenBack', values: [0, 0] },
    ],
  },
]

function server(list: unknown[] | null, person: ReturnType<typeof me> = me()) {
  mockApi((path) => {
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/school')
      return { status: 200, body: { setup_completed: true } }
    if (path === '/notifications/unread')
      return { status: 200, body: { unread: 0 } }
    if (path === '/dashboard')
      return list === null
        ? { status: 500, body: { message: 'x' } }
        : { status: 200, body: { currency: 'ETB', widgets: list } }
    return { status: 404, body: {} }
  })
}

describe('home dashboard', () => {
  it('shows the numbers and charts the server sends, in the school’s way', async () => {
    server(widgets)
    renderApp('/')

    const insights = await screen.findByRole('region', { name: 'Insights' })
    expect(
      within(insights).getByRole('link', {
        name: '1 student came on less than 80% of school days (last 30 days)',
      })
    ).toHaveAttribute('href', '/attendance')
    expect(
      within(insights).getByText(
        '2 students dropped 10 points or more in Mathematics (CAT 1)'
      )
    ).toBeInTheDocument()

    const today = await screen.findByRole('region', {
      name: 'Attendance today',
    })
    expect(within(today).getByText('3 of 5')).toBeInTheDocument()
    expect(within(today).getByText('91.5%')).toBeInTheDocument()
    expect(within(today).getByText('4')).toHaveClass('text-destructive')
    expect(within(today).getByText('No data')).toBeInTheDocument()
    expect(
      within(today).getByRole('link', { name: 'Classes taken' })
    ).toHaveAttribute('href', '/attendance')

    // The trend as a table: days in the school's calendar (E.C. here), gaps as "No data".
    const trend = screen.getByRole('region', {
      name: 'Attendance, last 30 days',
    })
    expect(
      within(trend).getByRole('img', { name: 'Attendance, last 30 days' })
    ).toBeInTheDocument()
    await userEvent.click(
      within(trend).getByRole('button', { name: 'Show as a table' })
    )
    const rows = within(within(trend).getByRole('table')).getAllByRole('row')
    expect(rows.map((r) => r.textContent)).toEqual([
      'DayPresent',
      '01/01/2019' + '50%',
      '04/01/2019No data',
      '05/01/2019' + '66.7%',
    ])
    await userEvent.click(
      within(trend).getByRole('button', { name: 'Show as a chart' })
    )
    expect(within(trend).queryByRole('table')).not.toBeInTheDocument()

    // Pointing at a day shows its value.
    const points = within(trend).getAllByTestId('chart-point')
    await userEvent.pointer({ target: points[2]!, keys: '[MouseLeft]' })
    expect(within(trend).getByRole('status')).toHaveTextContent('66.7%')

    // Money: exact amounts from cents, with a legend for two series.
    const classes = screen.getByRole('region', {
      name: 'Fees by class, this year',
    })
    expect(within(classes).getByText('Collected')).toBeInTheDocument()
    expect(within(classes).getByText(/20,300\.50/)).toBeInTheDocument()
    expect(within(classes).getByText(/5,000\.00/)).toBeInTheDocument()

    // Results: the exam's name under the title.
    const results = screen.getByRole('region', { name: 'Results by class' })
    expect(within(results).getByText('CAT 1')).toBeInTheDocument()
    expect(within(results).getByText('58.3%')).toBeInTheDocument()

    const months = screen.getByRole('region', {
      name: 'Fees received per month',
    })
    await userEvent.click(
      within(months).getByRole('button', { name: 'Show as a table' })
    )
    expect(
      within(within(months).getByRole('table')).getAllByRole('row')[2]
    ).toHaveTextContent(/October 2026.*20,300\.50/)
  })

  it('says so when there is nothing yet, or when it fails', async () => {
    // The owner holds every right, the family ones too, and still stays here.
    const base = me()
    server([], {
      ...base,
      access: {
        ...base.access,
        permissions: [...base.access.permissions, 'portal.view'],
      },
    })
    renderApp('/')
    expect(
      await screen.findByText(
        'Your dashboard fills up as you add students, attendance and fees.'
      )
    ).toBeInTheDocument()
  })

  it('sends families to their children, and students to their own page', async () => {
    const base = me()
    const parent = {
      ...base,
      access: { ...base.access, is_owner: false, permissions: ['portal.view'] },
    }
    server([], parent)
    const router = renderApp('/')
    await waitFor(() => expect(router.state.location.pathname).toBe('/portal'))

    const student = {
      ...base,
      access: { ...base.access, is_owner: false, permissions: ['portal.self'] },
    }
    server([], student)
    const second = renderApp('/')
    await waitFor(() =>
      expect(second.state.location.pathname).toBe('/portal/me')
    )
  })

  it('shows an error when the dashboard cannot load', async () => {
    server(null)
    renderApp('/')
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'The dashboard could not load.'
    )
  })
})
