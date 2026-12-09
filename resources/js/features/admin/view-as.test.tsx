import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api'
import { reloadTo } from '@/lib/reload-to'
import { leaveIfViewEnded } from '@/lib/view-as-ended'

vi.mock('@/lib/reload-to', () => ({ reloadTo: vi.fn() }))

const base = me()
function staff(role: 'owner' | 'support' | 'billing') {
  return {
    ...base,
    user: {
      ...base.user,
      platform_role: role,
      is_platform_staff: true,
      two_factor_enabled: true,
    },
  }
}

const detail = {
  id: 's1',
  name: 'Hillside',
  code: 'HILL',
  country: 'KE',
  currency: 'KES',
  status: 'active',
  is_demo: false,
  plan: { key: 'free', name: 'Free' },
  plan_ends_on: null,
  owner: { name: 'Amina', email: 'amina@hillside.test' },
  created_at: '2026-12-01T10:00:00Z',
  people: 3,
  branches: 1,
  timezone: 'Africa/Nairobi',
  calendar: 'gregorian',
  setup_completed: true,
  features: [],
}

const schoolBilling = {
  region: 'C',
  period: null,
  packs: 0,
  ends_on: null,
  grace_ends_on: null,
  lapsed: false,
  usage: [],
  invoices: [],
}

beforeEach(() => vi.mocked(reloadTo).mockClear())

describe('log in as (D162)', () => {
  it('lets the owner pick a person, give a reason and start', async () => {
    let started: unknown = null
    mockApi((path, init) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: staff('owner') } }
      if (path === '/platform/schools/s1') return { status: 200, body: detail }
      if (path === '/platform/schools/s1/billing')
        return { status: 200, body: schoolBilling }
      if (path.startsWith('/platform/schools/s1/members'))
        return {
          status: 200,
          body: {
            data: [
              {
                id: 'u1',
                name: 'Amina',
                email: 'amina@hillside.test',
                owner: true,
                roles: ['roles.owner'],
              },
              {
                id: 'u2',
                name: 'Tina Teacher',
                email: null,
                owner: false,
                roles: ['roles.teacher'],
              },
            ],
          },
        }
      if (path === '/platform/schools/s1/view-as') {
        started = JSON.parse(String(init.body))
        return { status: 200, body: { ok: true, minutes: 60 } }
      }
      return { status: 404, body: {} }
    })
    renderApp('/admin/schools/s1')

    await userEvent.click(
      await screen.findByRole('button', { name: 'Log in as…' })
    )
    const dialog = await screen.findByRole('dialog')
    expect(
      within(dialog).getByRole('button', { name: 'Choose a person' })
    ).toBeDisabled()
    await userEvent.click(
      await within(dialog).findByRole('button', { name: /Tina Teacher/ })
    )
    const go = within(dialog).getByRole('button', {
      name: 'Log in as Tina Teacher',
    })
    expect(go).toBeDisabled()
    await userEvent.type(
      within(dialog).getByLabelText('Reason (kept in the private log)'),
      'Ticket 42'
    )
    await userEvent.click(go)

    await waitFor(() =>
      expect(started).toEqual({ user: 'u2', reason: 'Ticket 42' })
    )
    expect(reloadTo).toHaveBeenCalledWith('/')
  })

  it('is only for the platform owner', async () => {
    mockApi((path) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: staff('support') } }
      if (path === '/platform/schools/s1') return { status: 200, body: detail }
      return { status: 200, body: { by_plan: [] } }
    })
    renderApp('/admin/schools/s1')

    expect(await screen.findByText('HILL · KE')).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Log in as…' })
    ).not.toBeInTheDocument()
  })

  it('shows the banner on every page and ends the view', async () => {
    let ended = false
    mockApi((path) => {
      if (path === '/auth/session')
        return {
          status: 200,
          body: {
            me: {
              ...base,
              view_as: {
                name: 'Tina Teacher',
                school: 'Hillside',
                ends_at: '2026-12-04T20:00:00Z',
              },
            },
          },
        }
      if (path === '/auth/view-as/end') {
        ended = true
        return { status: 200, body: { ok: true, school: 's1' } }
      }
      return { status: 200, body: { setup_completed: true } }
    })
    renderApp('/')

    const banner = await screen.findByText(
      /You are viewing as Tina Teacher \(Hillside\) until/
    )
    expect(banner).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'End' }))

    await waitFor(() => expect(ended).toBe(true))
    expect(reloadTo).toHaveBeenCalledWith('/admin/schools/s1')
  })

  it('goes back to Super Admin when the view has ended', () => {
    expect(
      leaveIfViewEnded(new ApiError(409, 'Ended', {}, 'view_as_ended'))
    ).toBe(true)
    expect(reloadTo).toHaveBeenCalledWith('/admin')
    expect(leaveIfViewEnded(new ApiError(409, 'Other', {}, 'conflict'))).toBe(
      false
    )
    expect(reloadTo).toHaveBeenCalledTimes(1)
  })
})

describe('helpers', () => {
  it('lists staff, adds a helper and changes a role', async () => {
    const sent: { method: string; path: string; body: unknown }[] = []
    mockApi((path, init) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: staff('owner') } }
      if (path === '/platform/staff' && (init.method ?? 'GET') === 'GET')
        return {
          status: 200,
          body: {
            data: [
              {
                id: 'o1',
                name: 'Kulmiss',
                email: 'k@schoolms.test',
                role: 'owner',
                two_factor: true,
              },
              {
                id: 'h1',
                name: 'Sara',
                email: 'sara@schoolms.test',
                role: 'support',
                two_factor: false,
              },
            ],
          },
        }
      sent.push({
        method: String(init.method),
        path,
        body: init.body ? JSON.parse(String(init.body)) : null,
      })
      if (path === '/platform/staff')
        return { status: 201, body: { id: 'h2', new_account: true } }
      return { status: 200, body: { ok: true } }
    })
    renderApp('/admin/staff')

    expect(await screen.findByText('Sara')).toBeInTheDocument()
    expect(screen.getByText('2-step sign-in not on yet')).toBeInTheDocument()
    // The owner cannot be changed or removed here.
    expect(
      screen.queryByRole('button', { name: 'Remove Kulmiss' })
    ).not.toBeInTheDocument()

    await userEvent.type(screen.getByLabelText('Name'), 'Ben Billing')
    await userEvent.type(screen.getByLabelText('Email'), 'ben@schoolms.test')
    await userEvent.click(screen.getByRole('combobox', { name: 'Role' }))
    await userEvent.click(
      await screen.findByRole('option', { name: 'Billing' })
    )
    await userEvent.click(screen.getByRole('button', { name: 'Add a helper' }))
    expect(
      await screen.findByText(
        'Helper added. We emailed a link to set a password.'
      )
    ).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Remove Sara' }))
    await userEvent.click(
      within(await screen.findByRole('alertdialog')).getByRole('button', {
        name: 'Remove',
      })
    )

    await waitFor(() =>
      expect(sent).toEqual([
        {
          method: 'POST',
          path: '/platform/staff',
          body: {
            name: 'Ben Billing',
            email: 'ben@schoolms.test',
            role: 'billing',
          },
        },
        { method: 'DELETE', path: '/platform/staff/h1', body: null },
      ])
    )
  })
})
