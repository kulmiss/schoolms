import { me, mockApi, renderApp } from '@/test/render'
import { screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'

function person(permissions: string[], calendar: 'gregorian' | 'ethiopian') {
  const base = me()
  return {
    ...base,
    modules: ['calendar'],
    school: { ...base.school, calendar, timezone: 'Africa/Addis_Ababa' },
    access: { ...base.access, is_owner: false, permissions },
  }
}

describe('calendar', () => {
  it('shows the Ethiopian month with its holidays and events', async () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    // 15 Sep 2026 = 5 Meskerem 2019 E.C.
    vi.setSystemTime(new Date('2026-09-15T08:00:00Z'))
    const fetchMock = mockApi((path) => {
      if (path === '/auth/session')
        return {
          status: 200,
          body: { me: person(['calendar.view'], 'ethiopian') },
        }
      return {
        status: 200,
        body: {
          holidays: [
            {
              id: 'h1',
              name: 'Meskel',
              starts_on: '2026-09-27',
              ends_on: '2026-09-27',
              branch: null,
            },
          ],
          events: [
            {
              id: 'e1',
              title: 'Parents day',
              description: null,
              starts_on: '2026-10-02',
              ends_on: '2026-10-02',
              starts_at: '09:00',
              ends_at: '12:00',
              audience: 'parents',
              branch: null,
            },
          ],
        },
      }
    })
    renderApp('/calendar')
    expect(
      await screen.findByRole('heading', { name: 'Meskerem 2019 E.C.' })
    ).toBeInTheDocument()
    expect((await screen.findAllByText('Meskel')).length).toBeGreaterThan(0)
    expect(screen.getAllByText('Parents day').length).toBeGreaterThan(0)
    // The list shows E.C. dates: 27 Sep 2026 = 17 Meskerem 2019.
    expect(screen.getByText('17/01/2019 E.C.')).toBeInTheDocument()
    // Read-only: no add buttons.
    expect(screen.queryByRole('button', { name: 'Add holiday' })).toBeNull()
    // The grid asks for whole weeks around the month.
    expect(
      fetchMock.mock.calls.some(([url]) =>
        String(url).startsWith('/api/v1/calendar?from=2026-09-07&to=2026-10-11')
      )
    ).toBe(true)
    vi.useRealTimers()
  })

  it('shows add buttons to people who manage the calendar', async () => {
    mockApi((path) =>
      path === '/auth/session'
        ? {
            status: 200,
            body: {
              me: person(['calendar.view', 'calendar.manage'], 'gregorian'),
            },
          }
        : { status: 200, body: { holidays: [], events: [], data: [] } }
    )
    renderApp('/calendar')
    expect(
      await screen.findByRole('button', { name: 'Add holiday' })
    ).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Add event' })
    ).toBeInTheDocument()
    expect(
      await screen.findByText('No holidays or events this month.')
    ).toBeInTheDocument()
  })
})
