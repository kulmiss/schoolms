import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it } from 'vitest'

const cards = (name: string) => [
  {
    key: 'attendance.child',
    title: 'attendance.portal.title',
    lines: [
      {
        label: 'attendance.portal.today',
        value_key: 'attendance.portal.notYet',
        tone: 'muted',
      },
      { label: 'attendance.portal.absent30', value: '1', tone: 'bad' },
    ],
    link: '/portal',
  },
  {
    key: 'fees.child',
    title: 'fees.portal.title',
    lines: [
      { label: 'fees.portal.owed', value: `${name} owes 45,000.00 KES` },
      { label: 'fees.portal.late', value: '15,000.00 KES', tone: 'bad' },
    ],
    note: 'fees.portal.locked',
  },
]

function server(children: { id: string; name: string }[]) {
  const person = {
    ...me(),
    modules: ['portal', 'notifications'],
    access: { ...me().access, is_owner: false, permissions: ['portal.view'] },
  }
  const calls: string[] = []
  mockApi((path) => {
    calls.push(path)
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/notifications/unread')
      return { status: 200, body: { unread: 0 } }
    if (path === '/notifications/preferences')
      return {
        status: 200,
        body: { school_channels: ['app'], push_key: '', data: [] },
      }
    if (path === '/portal')
      return {
        status: 200,
        body: {
          children: children.map((c) => ({
            ...c,
            number: 'S-1',
            place: 'Grade 1 A',
          })),
          cards: [
            {
              key: 'calendar.home',
              title: 'calendar.portal.title',
              lines: [
                {
                  label: 'calendar.portal.event',
                  value: '23/10/2026 · Sports day',
                },
              ],
            },
          ],
        },
      }
    const match = /^\/portal\/children\/(.+)$/.exec(path)
    if (match) {
      const child = children.find((c) => c.id === match[1])
      return {
        status: 200,
        body: { id: match[1], cards: cards(child?.name ?? '') },
      }
    }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

describe('parent portal', () => {
  beforeEach(() => localStorage.clear())

  it('shows the cards of the first child, translated, with the page cards', async () => {
    server([
      { id: 'a', name: 'Amina Otieno' },
      { id: 'z', name: 'Zawadi Otieno' },
    ])
    renderApp('/portal')
    const fees = await screen.findByRole('region', { name: 'Fees' })
    expect(
      within(fees).getByText('Amina Otieno owes 45,000.00 KES')
    ).toBeVisible()
    expect(
      within(fees).getByText('Results are held until the late fees are paid.')
    ).toBeVisible()
    const attendance = screen.getByRole('region', { name: 'Attendance' })
    expect(within(attendance).getByText('Not taken yet')).toBeVisible()
    expect(within(attendance).getByText('1')).toHaveClass('text-destructive')
    expect(screen.getByRole('region', { name: 'Coming up' })).toBeVisible()
    expect(screen.getByText('Amina Otieno · Grade 1 A')).toBeVisible()
  })

  it('switches child and remembers the choice', async () => {
    const calls = server([
      { id: 'a', name: 'Amina Otieno' },
      { id: 'z', name: 'Zawadi Otieno' },
    ])
    renderApp('/portal')
    await userEvent.click(
      await screen.findByRole('button', { name: 'Zawadi Otieno' })
    )
    expect(
      await screen.findByText('Zawadi Otieno owes 45,000.00 KES')
    ).toBeVisible()
    expect(calls).toContain('/portal/children/z')
    expect(localStorage.getItem('schoolms.portal-child')).toBe('z')
  })

  it('simple view: only the essentials, one line each, bigger', async () => {
    server([{ id: 'a', name: 'Amina Otieno' }])
    renderApp('/portal')
    await screen.findByRole('region', { name: 'Fees' })
    // One child: no switcher.
    expect(
      screen.queryByRole('group', { name: 'Choose a child' })
    ).not.toBeInTheDocument()
    await userEvent.click(screen.getByRole('switch', { name: 'Simple view' }))
    const fees = screen.getByRole('region', { name: 'Fees' })
    expect(within(fees).queryByText('15,000.00 KES')).not.toBeInTheDocument()
    expect(
      screen.queryByRole('region', { name: 'Coming up' })
    ).not.toBeInTheDocument()
    expect(localStorage.getItem('schoolms.portal-simple')).toBe('1')
    await waitFor(() =>
      expect(within(fees).getByRole('heading')).toHaveClass('text-xl')
    )
  })

  it('tells a person with no children linked', async () => {
    server([])
    renderApp('/portal')
    expect(
      await screen.findByText(
        'No children are linked to your account. Please ask the school.'
      )
    ).toBeVisible()
  })
})
