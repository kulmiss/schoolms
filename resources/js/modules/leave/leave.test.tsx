import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'

type Call = { path: string; method: string; body: unknown }

const mine = (canApprove: boolean) => ({
  year: { id: 'y1', name: '2026/2027' },
  years: [{ id: 'y1', name: '2026/2027' }],
  types: [
    {
      id: 'a',
      name: 'Annual leave',
      days_per_year: 21,
      paid: true,
      active: true,
    },
    {
      id: 'u',
      name: 'Unpaid leave',
      days_per_year: null,
      paid: false,
      active: true,
    },
  ],
  balances: [
    {
      type: 'Annual leave',
      paid: true,
      allowed: 21,
      taken: 3,
      waiting: 2,
      left: 16,
    },
    {
      type: 'Unpaid leave',
      paid: false,
      allowed: null,
      taken: 0,
      waiting: 0,
      left: null,
    },
  ],
  requests: [
    {
      id: 'r1',
      type: 'Annual leave',
      paid: true,
      starts_on: '2026-10-21',
      ends_on: '2026-10-22',
      days: 2,
      reason: 'Wedding',
      status: 'pending',
      decided_by: null,
      decision_note: null,
      own: true,
    },
  ],
  can_approve: canApprove,
})

function server(permissions: string[], canApprove = false) {
  const who = me()
  const person = {
    ...who,
    modules: ['leave', 'notifications'],
    access: { ...who.access, is_owner: false, permissions },
  }
  const calls: Call[] = []
  mockApi((path, init) => {
    const method = init.method ?? 'GET'
    const body = init.body ? (JSON.parse(String(init.body)) as unknown) : null
    calls.push({ path, method, body })
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/notifications/unread')
      return { status: 200, body: { unread: 0 } }
    if (path === '/notifications/preferences')
      return {
        status: 200,
        body: { school_channels: ['app'], push_key: '', data: [] },
      }
    if (path === '/leave/mine') return { status: 200, body: mine(canApprove) }
    if (path === '/leave' && method === 'POST')
      return { status: 201, body: { id: 'r2', days: 3 } }
    if (path.startsWith('/leave/requests'))
      return {
        status: 200,
        body: {
          more: false,
          data: [
            {
              ...mine(true).requests[0],
              id: 'r9',
              own: false,
              name: 'Tom Teacher',
              left: 14,
            },
          ],
        },
      }
    if (path === '/leave/types')
      return { status: 200, body: { data: mine(true).types } }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

beforeEach(() => {
  vi.setSystemTime(new Date('2026-10-20T09:00:00Z'))
})

describe('leave', () => {
  it('shows my balances and lets me cancel a waiting request', async () => {
    const calls = server(['leave.request'])
    renderApp('/leave')
    expect(await screen.findByText('16 of 21 days left')).toBeVisible()
    expect(screen.getByText('No day limit')).toBeVisible()
    expect(screen.getByText('Unpaid (cut from pay)')).toBeVisible()
    expect(screen.queryByRole('tab', { name: 'To decide' })).toBeNull()

    const list = screen.getByRole('list', { name: 'My leave' })
    expect(within(list).getByText(/2 working days/)).toBeVisible()
    await userEvent.click(within(list).getByRole('button', { name: 'Cancel' }))
    await userEvent.click(
      within(await screen.findByRole('alertdialog')).getByRole('button', {
        name: 'Yes, cancel it',
      })
    )
    await waitFor(() =>
      expect(calls.map((c) => `${c.method} ${c.path}`)).toContain(
        'POST /leave/r1/cancel'
      )
    )
  })

  it('asks for leave', async () => {
    const calls = server(['leave.request'])
    renderApp('/leave')
    await userEvent.click(
      await screen.findByRole('button', { name: 'Ask for leave' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send' }))
    expect(within(dialog).getByRole('alert')).toHaveTextContent(
      'Choose the kind of leave and both days.'
    )
    expect(calls.some((c) => c.path === '/leave' && c.method === 'POST')).toBe(
      false
    )
  })

  it('lets an approver decide with a note', async () => {
    const calls = server(['leave.request', 'leave.approve'], true)
    renderApp('/leave')
    await userEvent.click(await screen.findByRole('tab', { name: 'To decide' }))
    const list = await screen.findByRole('list', { name: 'To decide' })
    expect(within(list).getByText('Tom Teacher · Annual leave')).toBeVisible()
    expect(within(list).getByText('14 days left of this kind')).toBeVisible()
    await userEvent.click(
      within(list).getByRole('button', { name: 'Approve / Refuse' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(
      within(dialog).getByLabelText('Note to the person (optional)'),
      'Enjoy'
    )
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Approve' })
    )
    await waitFor(() =>
      expect(calls.find((c) => c.path === '/leave/r9/decide')?.body).toEqual({
        approve: true,
        note: 'Enjoy',
      })
    )
  })
})
