import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { clearStored } from '@/lib/offline-store'

const setup = {
  currency: 'KES',
  year: {
    id: 'y1',
    name: '2026/2027',
    archived: false,
    starts_on: '2026-09-01',
    ends_on: '2027-07-31',
  },
  years: [{ id: 'y1', name: '2026/2027', current: true }],
  types: [],
  classes: [{ id: 'c1', name: 'Grade 1', level: 'primary' }],
  plans: [],
}

const debtor = (id: string, name: string, overdue: string) => ({
  id,
  name,
  number: `SUN-${id}`,
  status: id === 's2' ? 'left' : 'active',
  place: 'Grade 1 A',
  owed: '45000.00',
  overdue,
  oldest_due: overdue === '0.00' ? null : '2026-09-05',
  ages: ['0.00', overdue, '0.00', '0.00'],
})

const day = (closed: boolean) => ({
  day: '2026-10-20',
  today: '2026-10-20',
  totals: {
    receipts: 2,
    cash: '1500.00',
    bank: '500.00',
    mobile: '0.00',
    cash_out: '200.00',
    expected_cash: '1300.00',
  },
  receipts: [],
  cash_out: [],
  closing: closed
    ? {
        id: 'k1',
        cashier: 'Cate Cashier',
        day: '2026-10-20',
        receipts: 2,
        expected_cash: '1300.00',
        counted_cash: '1200.00',
        difference: '-100.00',
        bank: '500.00',
        mobile: '0.00',
        cash_out: '200.00',
        reason: 'Change',
        closed_at: '2026-10-20T15:00:00Z',
        changed_since: false,
        reopened: null,
      }
    : null,
})

type Call = { path: string; method: string; body: unknown }

function server(permissions: string[], { closed = false } = {}) {
  const who = me()
  const person = {
    ...who,
    modules: ['fees'],
    access: { ...who.access, is_owner: false, permissions },
  }
  const calls: Call[] = []
  let isClosed = closed
  mockApi((path, init) => {
    const method = init.method ?? 'GET'
    calls.push({
      path,
      method,
      body: init.body ? (JSON.parse(String(init.body)) as unknown) : null,
    })
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path.startsWith('/fees/setup')) return { status: 200, body: setup }
    if (path === '/fees/waiting')
      return {
        status: 200,
        body: { today: '2026-10-20', advances: [], refunds: [] },
      }
    if (path === '/fees/lock')
      return { status: 200, body: { on: false, minimum: '0.00' } }
    if (path.startsWith('/fees/collection'))
      return {
        status: 200,
        body: {
          year: { id: path.includes('y0') ? 'y0' : 'y1', name: '2026/2027' },
          years: [
            { id: 'y1', name: '2026/2027', current: true },
            { id: 'y0', name: '2025/2026', current: false },
          ],
          classes: [
            {
              name: 'Grade 1',
              students: 2,
              charged: '90000.00',
              collected: '60000.00',
              owed: '30000.00',
              overdue: '0.00',
              rate: '66.7',
            },
            {
              name: null,
              students: 1,
              charged: '0.00',
              collected: '0.00',
              owed: '0.00',
              overdue: '0.00',
              rate: null,
            },
          ],
          totals: {
            students: 3,
            charged: '90000.00',
            collected: '60000.00',
            owed: '30000.00',
            overdue: '0.00',
            rate: '66.7',
          },
        },
      }
    if (path.startsWith('/fees/debtors?'))
      return {
        status: 200,
        body: {
          today: '2026-10-20',
          count: 2,
          page: 1,
          per_page: 50,
          totals: {
            owed: '90000.00',
            overdue: '15000.00',
            ages: ['0.00', '15000.00', '0.00', '0.00'],
          },
          data: [
            debtor('s1', 'Amina Otieno', '15000.00'),
            debtor('s2', 'Brian Otieno', '0.00'),
          ],
        },
      }
    if (path === '/fees/reminders/schedule')
      return { status: 200, body: { schedule: [-3, 10] } }
    if (path.startsWith('/fees/reminders'))
      return {
        status: 200,
        body: {
          day: '2026-10-20',
          schedule: [-7, 0, 7, 30],
          data: [
            {
              id: 's1',
              name: 'Amina Otieno',
              number: 'SUN-s1',
              place: 'Grade 1 A',
              total: '15000.00',
              items: [
                {
                  description: 'Tuition · Term 2',
                  due_on: '2026-10-27',
                  balance: '15000.00',
                  offset: -7,
                },
              ],
            },
          ],
        },
      }
    if (path.startsWith('/fees/closing?'))
      return { status: 200, body: day(isClosed) }
    if (path === '/fees/closing' && method === 'POST') {
      isClosed = true
      return { status: 201, body: day(true).closing }
    }
    if (path.startsWith('/fees/closings'))
      return {
        status: 200,
        body: {
          from: '2026-10-01',
          to: '2026-10-20',
          all: true,
          closings: isClosed ? [day(true).closing] : [],
          per_cashier: [],
          not_closed: isClosed
            ? []
            : [{ cashier: 'Cate Cashier', day: '2026-10-20', receipts: 2 }],
        },
      }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

beforeEach(async () => {
  vi.setSystemTime(new Date('2026-10-20T09:00:00Z'))
  await clearStored()
})

describe('debtors, reminders and cashier closing', () => {
  it('lists debtors with totals and filters them', async () => {
    const calls = server(['fees.view'])
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Reports' }))
    expect(
      await screen.findByText(/2 students owe .*90,000\.00/)
    ).toBeInTheDocument()
    // Collected vs owed first: per class, students with no class, and the total.
    const collection = screen.getByRole('table', { name: 'Collected vs owed' })
    expect(
      within(collection).getByRole('row', { name: /Grade 1 2 .*66\.7%/ })
    ).toBeInTheDocument()
    expect(
      within(collection).getByRole('row', { name: /No class 1 .*—/ })
    ).toBeInTheDocument()
    await userEvent.click(screen.getByRole('combobox', { name: 'School year' }))
    await userEvent.click(
      await screen.findByRole('option', { name: '2025/2026' })
    )
    await waitFor(() =>
      expect(calls.some((c) => c.path === '/fees/collection?year=y0')).toBe(
        true
      )
    )
    const table = screen.getByRole('table', { name: 'Debtors' })
    expect(within(table).getByText('Amina Otieno')).toBeInTheDocument()
    expect(within(table).getByText('former student')).toBeInTheDocument()

    await userEvent.click(
      screen.getByRole('checkbox', { name: 'Only overdue' })
    )
    await waitFor(() =>
      expect(calls.some((c) => c.path.includes('overdue=1'))).toBe(true)
    )
    const minimum = screen.getByLabelText('Owes at least')
    await userEvent.type(minimum, '1,000{Enter}')
    expect(
      await screen.findByText('Write an amount, like 500.00 (no commas).')
    ).toBeInTheDocument()
    await userEvent.clear(minimum)
    await userEvent.type(minimum, '1000{Enter}')
    await waitFor(() =>
      expect(calls.some((c) => c.path.includes('minimum=1000.00'))).toBe(true)
    )
  })

  it('shows who is due a reminder, and the schedule only managers change', async () => {
    const calls = server(['fees.view', 'fees.manage'])
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Reminders' }))
    expect(
      await screen.findByText(/Tuition · Term 2 .* 7 days before/)
    ).toBeInTheDocument()

    await userEvent.click(screen.getByRole('tab', { name: 'Fee setup' }))
    expect(
      await screen.findByText(
        '7 days before · on the due day · 7 days late · 30 days late'
      )
    ).toBeInTheDocument()
    const days = screen.getByLabelText('Reminder days')
    await userEvent.clear(days)
    await userEvent.type(days, '3, 3')
    await userEvent.click(
      screen.getByRole('button', { name: 'Save reminder days' })
    )
    expect(
      await screen.findByText(/Write whole days from -60 to 365/)
    ).toBeInTheDocument()
    await userEvent.clear(days)
    await userEvent.type(days, '10, -3')
    await userEvent.click(
      screen.getByRole('button', { name: 'Save reminder days' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/reminders/schedule')?.body
      ).toEqual({ days: [10, -3] })
    )
  })

  it('does not let others change the reminder days', async () => {
    server(['fees.view'])
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Fee setup' }))
    expect(await screen.findByLabelText('Reminder days')).toBeDisabled()
    expect(
      screen.queryByRole('button', { name: 'Save reminder days' })
    ).not.toBeInTheDocument()
  })

  it('closes the cashier day, asking why when the cash is short', async () => {
    const calls = server(['fees.view', 'fees.collect'])
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Cash' }))
    expect(await screen.findByText('Cash expected')).toBeInTheDocument()
    expect(
      screen.getByText('Days with money that nobody closed')
    ).toBeInTheDocument()

    const counted = screen.getByLabelText('Cash counted in the drawer')
    await userEvent.type(counted, '1200')
    expect(await screen.findByText(/Short by .*100\.00/)).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Close the day' }))
    expect(
      await screen.findByText('Write why the cash is different.')
    ).toBeInTheDocument()
    await userEvent.type(
      screen.getByLabelText('Why is it different?'),
      'Change'
    )
    await userEvent.click(screen.getByRole('button', { name: 'Close the day' }))
    const dialog = await screen.findByRole('alertdialog')
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Close the day' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/closing' && c.method === 'POST')
          ?.body
      ).toEqual({ day: '2026-10-20', counted: '1200.00', reason: 'Change' })
    )
    expect(
      await screen.findByText(/Closed\. Cash counted: .*1,200\.00/)
    ).toBeInTheDocument()
    // A cashier without the right to reopen sees no reopen button.
    expect(
      screen.queryByRole('button', { name: /Reopen the day/ })
    ).not.toBeInTheDocument()
  })

  it('sends no reason when the cash is exact', async () => {
    const calls = server(['fees.view', 'fees.collect'])
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Cash' }))
    await userEvent.type(
      await screen.findByLabelText('Cash counted in the drawer'),
      '1300'
    )
    expect(await screen.findByText('The cash is exact.')).toBeInTheDocument()
    expect(
      screen.queryByLabelText('Why is it different?')
    ).not.toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Close the day' }))
    await userEvent.click(
      within(await screen.findByRole('alertdialog')).getByRole('button', {
        name: 'Close the day',
      })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/closing' && c.method === 'POST')
          ?.body
      ).toEqual({ day: '2026-10-20', counted: '1300.00', reason: null })
    )
  })

  it('lets the accountant reopen a day with a reason', async () => {
    const calls = server(['fees.view', 'fees.collect', 'fees.reopen_day'], {
      closed: true,
    })
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Cash' }))
    await userEvent.click(
      await screen.findByRole('button', {
        name: /Reopen the day of Cate Cashier/,
      })
    )
    const dialog = await screen.findByRole('alertdialog')
    const confirm = within(dialog).getByRole('button', { name: 'Reopen' })
    expect(confirm).toBeDisabled()
    await userEvent.type(within(dialog).getByLabelText('Reason'), 'Late money')
    await userEvent.click(confirm)
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/closings/k1/reopen')?.body
      ).toEqual({ reason: 'Late money' })
    )
  })

  it('hides the Cash tab from people who neither take money nor reopen days', async () => {
    server(['fees.view'])
    renderApp('/fees')
    await screen.findByRole('tab', { name: 'Reports' })
    expect(screen.queryByRole('tab', { name: 'Cash' })).not.toBeInTheDocument()
  })
})
