import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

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

const overview = {
  schools: 2,
  new_schools_30_days: 0,
  demo_schools: 0,
  active_people: 10,
  by_status: { active: 2, read_only: 0, suspended: 0, closed: 0 },
  by_plan: [
    { key: 'free', name: 'Free', schools: 1 },
    { key: 'basic', name: 'Basic', schools: 0 },
    { key: 'pro', name: 'Pro', schools: 1 },
  ],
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

const unpaid = {
  id: 'i1',
  number: 'INV-2026-0001',
  plan: 'Basic',
  period: 'monthly',
  starts_on: '2026-12-10',
  ends_on: '2027-01-09',
  issued_on: '2026-12-10',
  due_on: '2026-12-10',
  total: 2500,
  total_text: '25.00 USD',
  status: 'unpaid',
  paid_on: null,
  receipt_number: null,
  void_reason: null,
  school: { id: 's1', name: 'Hillside', code: 'HILL' },
}

describe('Super Admin billing', () => {
  it('shows the price before activating and sends the choice', async () => {
    const quotes: unknown[] = []
    let activated: unknown = null
    mockApi((path, init) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: staff('billing') } }
      if (path === '/platform/overview') return { status: 200, body: overview }
      if (path === '/platform/schools/s1') return { status: 200, body: detail }
      if (path === '/platform/schools/s1/billing')
        return {
          status: 200,
          body: {
            region: 'C',
            period: null,
            packs: 0,
            ends_on: null,
            grace_ends_on: null,
            lapsed: false,
            usage: [{ key: 'students', used: 12, limit: 50 }],
            invoices: [],
          },
        }
      if (path === '/platform/schools/s1/billing/quote') {
        const body = JSON.parse(String(init.body)) as { plan: string }
        quotes.push(body)
        if (body.plan === 'basic')
          return {
            status: 200,
            body: {
              lines: [
                {
                  label: 'Basic plan, monthly',
                  quantity: 1,
                  unit: 2500,
                  amount: 2500,
                },
              ],
              subtotal: 2500,
              tax_rate: 1600,
              tax_name: 'VAT',
              tax: 400,
              total: 2900,
              starts_on: '2026-12-10',
              ends_on: '2027-01-09',
            },
          }
        return {
          status: 422,
          body: { message: 'This plan has no extra student packs.' },
        }
      }
      if (path === '/platform/schools/s1/billing/activate') {
        activated = JSON.parse(String(init.body))
        return { status: 201, body: unpaid }
      }
      return { status: 404, body: {} }
    })
    renderApp('/admin/schools/s1')

    expect(
      await screen.findByText('Active students: 12 of 50')
    ).toBeInTheDocument()
    await userEvent.click(
      screen.getByRole('button', { name: 'Activate or renew' })
    )
    const dialog = await screen.findByRole('dialog')
    // Free is never offered: it has no price.
    await userEvent.click(
      within(dialog).getByRole('combobox', { name: 'Plan' })
    )
    expect(
      screen.queryByRole('option', { name: 'Free' })
    ).not.toBeInTheDocument()
    await userEvent.click(await screen.findByRole('option', { name: 'Basic' }))

    expect(
      await within(dialog).findByText('Dec 10, 2026 – Jan 9, 2027 · $29.00')
    ).toBeInTheDocument()
    expect(
      within(dialog).getByText('Subtotal $25.00 · VAT 16% $4.00')
    ).toBeInTheDocument()
    const save = within(dialog).getByRole('button', {
      name: 'Activate or renew',
    })
    expect(save).toBeDisabled()

    await userEvent.type(
      within(dialog).getByLabelText('Reason (kept in the private log)'),
      'Paid by M-Pesa'
    )
    expect(save).toBeEnabled()

    // A choice the server refuses: the old price goes away and Save is blocked.
    await userEvent.click(
      within(dialog).getByRole('combobox', { name: 'Plan' })
    )
    await userEvent.click(await screen.findByRole('option', { name: 'Pro' }))
    expect(save).toBeDisabled()
    expect(
      await within(dialog).findByText('This plan has no extra student packs.')
    ).toBeInTheDocument()
    expect(within(dialog).queryByText(/\$29\.00/)).not.toBeInTheDocument()

    await userEvent.click(
      within(dialog).getByRole('combobox', { name: 'Plan' })
    )
    await userEvent.click(await screen.findByRole('option', { name: 'Basic' }))
    await within(dialog).findByText('Dec 10, 2026 – Jan 9, 2027 · $29.00')
    await userEvent.click(save)

    await waitFor(() =>
      expect(activated).toEqual({
        plan: 'basic',
        period: 'monthly',
        packs: 0,
        reason: 'Paid by M-Pesa',
      })
    )
    expect(
      await screen.findByText('Invoice INV-2026-0001 made.')
    ).toBeInTheDocument()
    expect(quotes.length).toBeGreaterThanOrEqual(3)
  })

  it('marks an invoice paid', async () => {
    let paid: unknown = null
    mockApi((path, init) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: staff('billing') } }
      if (path.startsWith('/platform/billing/invoices?'))
        return {
          status: 200,
          body: {
            data: [unpaid],
            meta: { current_page: 1, last_page: 1, total: 1 },
          },
        }
      if (path === '/platform/billing/invoices/i1/paid') {
        paid = JSON.parse(String(init.body))
        return { status: 200, body: { ...unpaid, status: 'paid' } }
      }
      return { status: 404, body: {} }
    })
    renderApp('/admin/billing')

    expect(await screen.findByText('Hillside (HILL)')).toBeInTheDocument()
    // The billing helper does not manage company details.
    expect(
      screen.queryByRole('tab', { name: 'Company & regions' })
    ).not.toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Mark paid' }))
    const dialog = await screen.findByRole('dialog')
    const date = within(dialog).getByLabelText('Paid on')
    await userEvent.clear(date)
    await userEvent.type(date, '2026-12-11')
    await userEvent.type(
      within(dialog).getByLabelText('Reference (optional)'),
      ' QX81 '
    )
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Mark paid' })
    )

    await waitFor(() =>
      expect(paid).toEqual({
        paid_on: '2026-12-11',
        method: 'bank',
        reference: 'QX81',
      })
    )
  })

  it('edits prices in dollars and sends cents', async () => {
    let saved: Record<string, unknown> | null = null
    const plan = {
      key: 'basic',
      name: 'Basic',
      is_active: true,
      schools: 0,
      max_students: 300,
      max_branches: 1,
      max_staff: null,
      storage_mb: 10240,
      price_a: 9900,
      price_b: 4900,
      price_c: 2500,
      pack_a: null,
      pack_b: null,
      pack_c: null,
    }
    mockApi((path, init) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: staff('owner') } }
      if (path === '/platform/plans')
        return { status: 200, body: { data: [plan] } }
      if (path === '/platform/plans/basic') {
        saved = JSON.parse(String(init.body)) as Record<string, unknown>
        return { status: 200, body: plan }
      }
      return { status: 404, body: {} }
    })
    renderApp('/admin/plans')

    await userEvent.click(await screen.findByRole('button', { name: 'Edit' }))
    const dialog = await screen.findByRole('dialog')
    const regionC = within(dialog).getAllByLabelText('Region C')[0]!
    expect(regionC).toHaveValue('25.00')
    await userEvent.clear(regionC)
    await userEvent.type(regionC, '30.5')
    const packA = within(dialog).getAllByLabelText('Region A')[1]!
    await userEvent.type(packA, 'abc')
    expect(within(dialog).getByRole('button', { name: 'Save' })).toBeDisabled()
    await userEvent.clear(packA)
    await userEvent.type(packA, '0')
    expect(within(dialog).getByRole('button', { name: 'Save' })).toBeDisabled()
    await userEvent.clear(packA)
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))

    await waitFor(() => expect(saved).not.toBeNull())
    expect(saved).toMatchObject({
      price_a: 9900,
      price_b: 4900,
      price_c: 3050,
      pack_a: null,
      pack_b: null,
      pack_c: null,
    })
  })
})
