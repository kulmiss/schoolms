import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

type Call = { path: string; method: string; body: unknown }

const list = {
  unread: 1,
  page: 1,
  more: false,
  data: [
    {
      id: 'n1',
      type: 'attendance.absent',
      title: 'Amina was absent',
      body: 'Amina Otieno was absent today.',
      url: '/notifications',
      read: false,
      at: '2026-10-20T07:00:00Z',
    },
    {
      id: 'n2',
      type: 'fees.receipt',
      title: 'Payment received',
      body: 'Receipt MAIN-000001',
      url: null,
      read: true,
      at: '2026-10-19T07:00:00Z',
    },
  ],
}

const preferences = {
  school_channels: ['app', 'email', 'sms'],
  push_key: '',
  data: [
    {
      type: 'attendance.absent',
      label: 'notifications.channels.app',
      channels: { app: true, push: false, email: true, sms: false },
    },
  ],
}

const school = (provider = false, owner = true) => ({
  channels: { push: true, email: true, sms: false, whatsapp: false },
  credits: 25,
  credit_lines: [],
  provider: provider
    ? { account_sid: 'AC123', sms_from: '+254700000000', whatsapp_from: null }
    : null,
  can_edit_provider: owner,
  last_week: [],
})

function server(permissions: string[], { owner = true, platform = '' } = {}) {
  const who = me()
  const person = {
    ...who,
    user: {
      ...who.user,
      platform_role: platform || null,
      is_platform_staff: platform !== '',
      two_factor_enabled: platform !== '',
    },
    modules: ['notifications'],
    access: { ...who.access, is_owner: owner, permissions },
  }
  const calls: Call[] = []
  let unread = 1
  mockApi((path, init) => {
    const method = init.method ?? 'GET'
    calls.push({
      path,
      method,
      body: init.body ? (JSON.parse(String(init.body)) as unknown) : null,
    })
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/notifications/unread')
      return { status: 200, body: { unread } }
    if (path.startsWith('/notifications?page='))
      return { status: 200, body: { ...list, unread } }
    if (path === '/notifications/read-all') {
      unread = 0
      return { status: 200, body: { ok: true } }
    }
    if (path === '/notifications/preferences' && method === 'GET')
      return { status: 200, body: preferences }
    if (path === '/notifications/school' && method === 'PUT')
      return {
        status: 200,
        body: {
          ...school(false, owner),
          channels: { push: true, email: true, sms: true, whatsapp: false },
        },
      }
    if (path === '/notifications/school')
      return { status: 200, body: school(false, owner) }
    if (path === '/notifications/school/provider')
      return {
        status: 422,
        body: {
          message: 'Bad',
          errors: { sms_from: ['Write the number in international form.'] },
        },
      }
    if (path.startsWith('/platform/schools/s9/credits'))
      return {
        status: 200,
        body: {
          balance: method === 'POST' ? 125 : 25,
          lines: [],
        },
      }
    if (path === '/platform/schools/s9/billing')
      return {
        status: 200,
        body: {
          region: 'C',
          period: null,
          packs: 0,
          ends_on: null,
          grace_ends_on: null,
          lapsed: false,
          usage: [],
          invoices: [],
        },
      }
    if (path === '/platform/schools/s9')
      return {
        status: 200,
        body: {
          id: 's9',
          name: 'Hope',
          code: 'HOPE',
          status: 'active',
          plan: { key: 'pro', name: 'Pro' },
          is_demo: false,
          students: 1,
          people: 1,
          branches: 1,
          timezone: 'UTC',
          calendar: 'gregorian',
          setup_completed: true,
          created_at: '2026-01-01T00:00:00Z',
          features: [],
        },
      }
    if (path === '/platform/overview')
      return {
        status: 200,
        body: {
          schools: 1,
          new_schools_30_days: 0,
          demo_schools: 0,
          active_people: 1,
          by_status: { active: 1, read_only: 0, suspended: 0, closed: 0 },
          by_plan: [],
        },
      }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

describe('notifications', () => {
  it('shows the unread count on the bell and the latest ones', async () => {
    server([])
    renderApp('/notifications')
    const bell = await screen.findByRole('button', {
      name: 'Notifications: 1 new',
    })
    await userEvent.click(bell)
    const popover = await screen.findByRole('dialog')
    expect(within(popover).getByText('Amina was absent')).toBeInTheDocument()
    expect(within(popover).getByRole('link', { name: 'See all' })).toBeVisible()
  })

  it('marks everything as read', async () => {
    const calls = server([])
    renderApp('/notifications')
    expect(
      await screen.findByText('Amina Otieno was absent today.')
    ).toBeInTheDocument()
    await userEvent.click(
      screen.getByRole('button', { name: 'Mark all as read' })
    )
    await waitFor(() =>
      expect(calls.some((c) => c.path === '/notifications/read-all')).toBe(true)
    )
    expect(
      await screen.findByRole('button', { name: 'Notifications' })
    ).toBeInTheDocument()
  })

  it('lets a person choose channels per kind, the app always on', async () => {
    const calls = server([])
    renderApp('/settings/notifications')
    const sms = await screen.findByRole('checkbox', {
      name: 'In the app by SMS',
    })
    expect(
      screen.getByRole('checkbox', { name: 'In the app by In the app' })
    ).toBeDisabled()
    // Push is off for the school: no column.
    expect(
      screen.queryByRole('columnheader', { name: 'Phone / browser' })
    ).not.toBeInTheDocument()
    await userEvent.click(sms)
    await waitFor(() =>
      expect(
        calls.find(
          (c) => c.path === '/notifications/preferences' && c.method === 'PUT'
        )?.body
      ).toEqual({ type: 'attendance.absent', channel: 'sms', enabled: true })
    )
  })

  it('lets the principal switch channels but not set the own SMS account', async () => {
    const calls = server(['notifications.manage'], { owner: false })
    renderApp('/settings/school-notifications')
    expect(await screen.findByText('25 credits left.')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('switch', { name: 'SMS' }))
    await waitFor(() =>
      expect(
        calls.find(
          (c) => c.path === '/notifications/school' && c.method === 'PUT'
        )?.body
      ).toEqual({ push: true, email: true, sms: true, whatsapp: false })
    )
    expect(
      screen.getByText("Only the owner can set the school's own SMS account.")
    ).toBeInTheDocument()
    expect(screen.queryByLabelText('Auth token')).not.toBeInTheDocument()
  })

  it('shows the owner what is wrong with the SMS account', async () => {
    server(['notifications.manage'])
    renderApp('/settings/school-notifications')
    await userEvent.type(await screen.findByLabelText('Account SID'), 'AC123')
    await userEvent.type(screen.getByLabelText('Auth token'), 'secret')
    await userEvent.type(screen.getByLabelText('SMS number (+…)'), '0712')
    await userEvent.click(screen.getByRole('button', { name: 'Save account' }))
    expect(
      await screen.findByText('Write the number in international form.')
    ).toBeInTheDocument()
  })

  it('hides the school settings from people without the right', async () => {
    server([], { owner: false })
    renderApp('/settings/school-notifications')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })

  it('lets billing staff add credits to a school', async () => {
    const calls = server([], { platform: 'billing' })
    renderApp('/admin/schools/s9')
    const amount = await screen.findByLabelText('Credits (+ or −)')
    await userEvent.type(amount, '0')
    await userEvent.click(screen.getByRole('button', { name: 'Add' }))
    expect(
      await screen.findByText('Write a whole number, not 0.')
    ).toBeInTheDocument()
    await userEvent.clear(amount)
    await userEvent.type(amount, '100')
    await userEvent.type(
      screen.getByLabelText('Note (e.g. paid by M-Pesa)'),
      'M-Pesa'
    )
    await userEvent.click(screen.getByRole('button', { name: 'Add' }))
    await waitFor(() =>
      expect(
        calls.find(
          (c) =>
            c.path === '/platform/schools/s9/credits' && c.method === 'POST'
        )?.body
      ).toEqual({ amount: 100, note: 'M-Pesa' })
    )
    expect(await screen.findByText('125 credits left.')).toBeInTheDocument()
  })
})
