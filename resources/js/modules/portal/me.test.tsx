import { me, mockApi, renderApp } from '@/test/render'
import { screen, within } from '@testing-library/react'
import { describe, expect, it } from 'vitest'

function server(linked: boolean) {
  const person = {
    ...me(),
    modules: ['portal', 'notifications'],
    access: { ...me().access, is_owner: false, permissions: ['portal.self'] },
  }
  mockApi((path) => {
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/notifications/unread')
      return { status: 200, body: { unread: 0 } }
    if (path === '/notifications/preferences')
      return {
        status: 200,
        body: { school_channels: ['app'], push_key: '', data: [] },
      }
    if (path === '/portal/me')
      return {
        status: 200,
        body: linked
          ? {
              student: {
                id: 'a',
                name: 'Amina Otieno',
                number: 'S-1',
                place: 'Grade 7 A',
              },
              cards: [
                {
                  key: 'timetable.today',
                  title: 'timetable.portal.title',
                  lines: [
                    {
                      label: 'timetable.portal.lesson',
                      value: '08:40 · French',
                    },
                  ],
                  link: '/portal/timetable/a',
                },
              ],
            }
          : { student: null, cards: [] },
      }
    if (path === '/timetable/portal/a')
      return {
        status: 200,
        body: {
          days: [
            {
              weekday: 1,
              lessons: [
                {
                  period: 'P1',
                  starts_at: '08:00',
                  ends_at: '08:40',
                  subject: 'Mathematics',
                  teacher: 'Tom Teacher',
                },
              ],
            },
            { weekday: 2, lessons: [] },
          ],
        },
      }
    return { status: 200, body: { ok: true } }
  })
}

describe('student page', () => {
  it("shows the student's own cards", async () => {
    server(true)
    renderApp('/portal/me')
    const today = await screen.findByRole('region', { name: "Today's lessons" })
    expect(within(today).getByText('08:40 · French')).toBeVisible()
    expect(screen.getByText('Amina Otieno · Grade 7 A')).toBeVisible()
    expect(
      within(today).getByRole('link', { name: 'See more' })
    ).toHaveAttribute('href', '/portal/timetable/a')
  })

  it('tells an account that is not a student', async () => {
    server(false)
    renderApp('/portal/me')
    expect(
      await screen.findByText(
        'Your account is not linked to a student. Please ask the school.'
      )
    ).toBeVisible()
  })

  it('shows the week, only days with lessons, and goes back to the own page', async () => {
    server(true)
    renderApp('/portal/timetable/a')
    const monday = await screen.findByRole('region', { name: 'Monday' })
    expect(within(monday).getByText('08:00–08:40')).toBeVisible()
    expect(within(monday).getByText('· Tom Teacher')).toBeVisible()
    expect(
      screen.queryByRole('region', { name: 'Tuesday' })
    ).not.toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'My school' })).toHaveAttribute(
      'href',
      '/portal/me'
    )
  })
})
