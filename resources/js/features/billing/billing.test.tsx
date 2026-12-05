import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

const base = me()
const owner = (overrides: Record<string, unknown> = {}) => ({
  ...base,
  school: { ...base.school, calendar: 'gregorian', timezone: 'Africa/Nairobi' },
  ...overrides,
})

const invoice = {
  id: 'i1',
  number: 'INV-2026-0001',
  plan: 'Pro',
  period: 'monthly',
  starts_on: '2026-12-10',
  ends_on: '2027-01-09',
  issued_on: '2026-12-10',
  due_on: '2026-12-10',
  total: 6900,
  total_text: '69.00 USD',
  status: 'paid',
  paid_on: '2026-12-11',
  receipt_number: 'RCT-2026-0001',
  void_reason: null,
}

const page = (request: unknown = null) => ({
  plan: { key: 'pro', name: 'Pro' },
  period: 'monthly',
  packs: 1,
  ends_on: '2027-01-09',
  grace_ends_on: '2027-01-16',
  days_left: 30,
  read_only: false,
  demo: false,
  usage: [
    { key: 'branches', used: 1, limit: 3 },
    { key: 'students', used: 1600, limit: 1500 },
  ],
  prices: [
    {
      key: 'basic',
      name: 'Basic',
      max_students: 300,
      max_branches: 1,
      prices: { monthly: 2500, term: 9500, yearly: 25000 },
      pack: null,
    },
    {
      key: 'pro',
      name: 'Pro',
      max_students: 1000,
      max_branches: 3,
      prices: { monthly: 6900, term: 26220, yearly: 69000 },
      pack: { monthly: 2500, term: 9500, yearly: 25000 },
    },
  ],
  invoices: [invoice],
  request,
})

describe('plan & billing page', () => {
  it('shows the plan, use and invoices, and sends an upgrade request', async () => {
    let sent: unknown = null
    const asked: string[] = []
    mockApi((path, init) => {
      asked.push(path)
      if (path === '/auth/session')
        return { status: 200, body: { me: owner() } }
      if (path === '/billing')
        return {
          status: 200,
          body: page(
            sent
              ? {
                  id: 'r1',
                  plan: 'Pro',
                  period: 'term',
                  packs: 2,
                  created_at: '2026-12-10T06:00:00Z',
                }
              : null
          ),
        }
      if (path === '/billing/upgrade-requests' && init.method === 'POST') {
        sent = JSON.parse(String(init.body))
        return { status: 201, body: { id: 'r1' } }
      }
      return { status: 404, body: {} }
    })
    renderApp('/settings/billing')

    expect(await screen.findByText('Paid until 09/01/2027')).toBeInTheDocument()
    expect(screen.getByText('+1 extra 500-student pack')).toBeInTheDocument()
    expect(screen.getByText('1,600 of 1,500')).toHaveClass('text-destructive')
    expect(screen.getByText('1 of 3')).not.toHaveClass('text-destructive')
    expect(
      screen.getByRole('button', { name: 'Download receipt RCT-2026-0001' })
    ).toBeInTheDocument()

    // Pro, per term, 2 packs: 262.20 + 2 × 95.00 = 452.20
    await userEvent.click(
      screen.getByRole('combobox', { name: 'How often you pay' })
    )
    await userEvent.click(
      await screen.findByRole('option', {
        name: 'Per term (4 months) · $262.20',
      })
    )
    const packs = screen.getByLabelText('Extra 500-student packs')
    await userEvent.clear(packs)
    await userEvent.type(packs, '2')
    expect(screen.getByText('Price: $452.20')).toBeInTheDocument()
    await userEvent.type(screen.getByLabelText('Message (optional)'), 'Call me')
    await userEvent.click(screen.getByRole('button', { name: 'Send request' }))

    await waitFor(() =>
      expect(sent).toEqual({
        plan: 'pro',
        period: 'term',
        packs: 2,
        message: 'Call me',
      })
    )
    expect(
      await screen.findByText(/You asked for Pro on 10\/12\/2026/)
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Send request' })
    ).not.toBeInTheDocument()
  })

  it('blocks sending while the number of packs is not a number', async () => {
    mockApi((path) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: owner() } }
      if (path === '/billing') return { status: 200, body: page() }
      return { status: 404, body: {} }
    })
    renderApp('/settings/billing')

    const packs = await screen.findByLabelText('Extra 500-student packs')
    await userEvent.clear(packs)
    expect(screen.getByRole('button', { name: 'Send request' })).toBeDisabled()
    await userEvent.type(packs, '201')
    expect(screen.getByRole('button', { name: 'Send request' })).toBeDisabled()
    await userEvent.clear(packs)
    await userEvent.type(packs, '0')
    expect(screen.getByRole('button', { name: 'Send request' })).toBeEnabled()
  })

  it('shows no request form in the demo school', async () => {
    mockApi((path) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: owner() } }
      if (path === '/billing')
        return { status: 200, body: { ...page(), demo: true } }
      return { status: 404, body: {} }
    })
    renderApp('/settings/billing')

    expect(
      await screen.findByText('This is a demo school. It is never billed.')
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Send request' })
    ).not.toBeInTheDocument()
  })

  it('does not exist for people who are not the owner', async () => {
    mockApi((path) =>
      path === '/auth/session'
        ? {
            status: 200,
            body: {
              me: owner({ access: { ...base.access, is_owner: false } }),
            },
          }
        : { status: 404, body: {} }
    )
    renderApp('/settings/billing')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })
})

describe('plan banner', () => {
  const show = (billing: unknown, status = 'active') => {
    const person = owner({ billing })
    mockApi((path) =>
      path === '/auth/session'
        ? {
            status: 200,
            body: {
              me: { ...person, school: { ...person.school, status } },
            },
          }
        : { status: 200, body: { setup_completed: true } }
    )
    renderApp('/')
  }

  it('warns the owner 14 days before the end', async () => {
    show({
      ends_on: '2027-01-09',
      days_left: 5,
      grace_days: 7,
      read_only: false,
    })
    const banner = await screen.findByRole('status')
    expect(banner).toHaveTextContent('Your plan ends in 5 days (09/01/2027).')
    expect(within(banner).getByRole('link', { name: 'Renew' })).toHaveAttribute(
      'href',
      '/settings/billing'
    )
  })

  it('says nothing earlier', async () => {
    show({
      ends_on: '2027-01-30',
      days_left: 15,
      grace_days: 7,
      read_only: false,
    })
    await screen.findByText('Hillside School')
    expect(screen.queryByText(/Your plan ends/)).not.toBeInTheDocument()
  })

  it('shows the last day and the grace days', async () => {
    show({
      ends_on: '2027-01-09',
      days_left: 0,
      grace_days: 7,
      read_only: false,
    })
    expect(await screen.findByRole('status')).toHaveTextContent(
      'Your plan ends today.'
    )
  })

  it('shows until when the grace lasts', async () => {
    show({
      ends_on: '2027-01-30',
      days_left: -2,
      grace_days: 7,
      read_only: false,
    })
    expect(await screen.findByRole('status')).toHaveTextContent(
      'Your plan has ended. It keeps working until 06/02/2027.'
    )
  })

  it('shows read-only because of the plan to the owner with a way to renew', async () => {
    show(
      { ends_on: '2026-11-30', days_left: -10, grace_days: 7, read_only: true },
      'read_only'
    )
    const banner = await screen.findByRole('status')
    expect(banner).toHaveTextContent(
      'Your plan has ended. The school is read-only.'
    )
    expect(
      within(banner).getByRole('link', { name: 'Renew' })
    ).toBeInTheDocument()
  })

  it('keeps a read-only set by Super Admin first', async () => {
    show(
      { ends_on: '2027-01-09', days_left: 5, grace_days: 7, read_only: false },
      'read_only'
    )
    expect(await screen.findByRole('status')).toHaveTextContent(
      'This school is read-only for now.'
    )
  })
})
