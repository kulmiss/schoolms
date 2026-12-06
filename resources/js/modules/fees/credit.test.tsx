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
  classes: [],
  plans: [],
}

const refund = (status: 'waiting' | 'approved') => ({
  id: 'r1',
  kind: 'credit',
  amount: '600.00',
  reason: 'Leaving',
  status,
  asked_on: '2026-10-20T08:00:00Z',
  method: null,
  reference: null,
  paid_on: null,
})

const account = (locked = false) => ({
  currency: 'KES',
  today: '2026-10-20',
  locked,
  credit: { balance: '1000.00', reserved: '600.00' },
  refunds: [refund('approved')],
  discounts: [],
  payments: [
    {
      id: 'p1',
      receipt_no: 'MAIN-000001',
      amount: '46000.00',
      method: 'cash',
      reference: null,
      paid_on: '2026-10-20',
      advance: '1000.00',
      advance_status: 'approved',
      voided: null,
    },
  ],
  student: {
    id: 's1',
    name: 'Amina Otieno',
    number: 'SUN-0001',
    status: 'active',
  },
  totals: {
    charged: '15000.00',
    discount: '0.00',
    paid: '0.00',
    balance: '15000.00',
    overdue: '15000.00',
  },
  charges: [],
})

const waiting = {
  today: '2026-10-20',
  advances: [
    {
      id: 'p9',
      receipt_no: 'MAIN-000009',
      amount: '500.00',
      paid_on: '2026-10-19',
      student: { id: 's1', name: 'Amina Otieno', number: 'SUN-0001' },
    },
  ],
  refunds: [
    {
      ...refund('waiting'),
      student: { id: 's1', name: 'Amina Otieno', number: 'SUN-0001' },
    },
  ],
}

type Call = { path: string; method: string; body: unknown }

function server(permissions: string[], owner = false, { locked = false } = {}) {
  const who = me()
  const person = {
    ...who,
    modules: ['fees'],
    access: { ...who.access, is_owner: owner, permissions },
  }
  const calls: Call[] = []
  mockApi((path, init) => {
    const method = init.method ?? 'GET'
    calls.push({
      path,
      method,
      body: init.body ? (JSON.parse(String(init.body)) as unknown) : null,
    })
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path.startsWith('/fees/setup')) return { status: 200, body: setup }
    if (path === '/fees/waiting') return { status: 200, body: waiting }
    if (path.startsWith('/fees/reminders'))
      return {
        status: 200,
        body: { day: '2026-10-20', schedule: [-7, 0, 7, 30], data: [] },
      }
    if (path === '/fees/lock')
      return {
        status: 200,
        body:
          method === 'PUT'
            ? { on: true, minimum: '500.00' }
            : { on: false, minimum: '0.00' },
      }
    if (path.startsWith('/fees/students?'))
      return {
        status: 200,
        body: {
          data: [
            {
              id: 's1',
              name: 'Amina Otieno',
              number: 'SUN-0001',
              status: 'active',
              balance: '15000.00',
            },
          ],
        },
      }
    if (path === '/fees/students/s1')
      return { status: 200, body: account(locked) }
    if (path === '/fees/students/s1/payments')
      return {
        status: 201,
        body: {
          ...account().payments[0],
          advance: '1000.00',
          advance_status: 'waiting',
          balance_after: '0.00',
        },
      }
    if (path === '/fees/students/s1/refunds')
      return { status: 201, body: refund('waiting') }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

async function openAmina() {
  renderApp('/fees')
  await userEvent.type(await screen.findByLabelText('Find a student'), 'ami')
  await userEvent.click(
    await screen.findByRole('button', { name: /Amina Otieno/ })
  )
  await screen.findByText('SUN-0001', { selector: 'p' })
}

beforeEach(async () => {
  vi.setSystemTime(new Date('2026-10-20T09:00:00Z'))
  await clearStored()
})

describe('extra money, credit and the fee lock', () => {
  it('takes more than is owed only after the cashier ticks the box', async () => {
    const calls = server(['fees.view', 'fees.collect'])
    await openAmina()
    await userEvent.click(screen.getByRole('button', { name: 'Take payment' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(
      within(dialog).getByLabelText('Amount received'),
      '16000'
    )
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Save and make receipt' })
    )
    expect(
      await within(dialog).findByText(/This is more than is owed/)
    ).toBeInTheDocument()
    expect(calls.some((c) => c.path === '/fees/students/s1/payments')).toBe(
      false
    )

    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: /Keep the extra money/ })
    )
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Save and make receipt' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/students/s1/payments')?.body
      ).toMatchObject({ amount: '16000.00', extra: true })
    )
  })

  it('never shows the box when the amount is not above what is owed', async () => {
    server(['fees.view', 'fees.collect'])
    await openAmina()
    await userEvent.click(screen.getByRole('button', { name: 'Take payment' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(
      within(dialog).getByLabelText('Amount received'),
      '15000'
    )
    expect(
      within(dialog).queryByRole('checkbox', { name: /Keep the extra money/ })
    ).not.toBeInTheDocument()
  })

  it('shows credit, asks to give it back, and marks a refund as given back', async () => {
    const calls = server(['fees.view', 'fees.manage', 'fees.collect'])
    await openAmina()
    expect(screen.getByText(/Credit: .*1,000\.00/)).toBeInTheDocument()
    expect(
      screen.getByText(/600\.00 of it waits to be given back/)
    ).toBeInTheDocument()
    expect(
      screen.getByText(/Extra .*1,000\.00: kept as credit/)
    ).toBeInTheDocument()

    await userEvent.click(
      screen.getByRole('button', { name: 'Give credit back' })
    )
    const ask = await screen.findByRole('dialog')
    await userEvent.type(
      within(ask).getByLabelText('Amount to give back'),
      '400'
    )
    await userEvent.click(
      within(ask).getByRole('button', { name: 'Ask the owner' })
    )
    expect(await within(ask).findByText('Write a reason.')).toBeInTheDocument()
    await userEvent.type(within(ask).getByLabelText('Reason'), ' Leaving ')
    await userEvent.click(
      within(ask).getByRole('button', { name: 'Ask the owner' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/students/s1/refunds')?.body
      ).toEqual({ amount: '400.00', reason: 'Leaving' })
    )

    await userEvent.click(
      await screen.findByRole('button', { name: 'Mark as given back' })
    )
    const paid = await screen.findByRole('dialog')
    await userEvent.click(
      within(paid).getByRole('combobox', { name: 'Given back by' })
    )
    await userEvent.click(await screen.findByRole('option', { name: 'Bank' }))
    await userEvent.click(
      within(paid).getByRole('button', { name: 'Mark as given back' })
    )
    expect(
      await within(paid).findByText('Enter the reference.')
    ).toBeInTheDocument()
    await userEvent.type(
      within(paid).getByLabelText('Bank or mobile money reference'),
      'TRX9'
    )
    await userEvent.click(
      within(paid).getByRole('button', { name: 'Mark as given back' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/refunds/r1/paid')?.body
      ).toEqual({ method: 'bank', reference: 'TRX9', paid_on: '2026-10-20' })
    )
  })

  it('lets only the owner decide what waits', async () => {
    const calls = server(['fees.view'], true)
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: /Waiting/ }))
    await userEvent.click(
      await screen.findByRole('button', {
        name: 'Keep the extra money on receipt MAIN-000009 as credit',
      })
    )
    await waitFor(() =>
      expect(
        calls.some((c) => c.path === '/fees/payments/p9/advance/approve')
      ).toBe(true)
    )

    await userEvent.click(
      screen.getByRole('button', {
        name: 'Give back the extra money on receipt MAIN-000009',
      })
    )
    const dialog = await screen.findByRole('alertdialog')
    const confirm = within(dialog).getByRole('button', { name: 'Give it back' })
    expect(confirm).toBeDisabled()
    await userEvent.type(within(dialog).getByLabelText('Reason'), 'Mistake')
    await userEvent.click(confirm)
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/payments/p9/advance/refuse')?.body
      ).toEqual({ reason: 'Mistake' })
    )

    await userEvent.click(screen.getByRole('button', { name: 'Refuse' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/refunds/r1/decide')?.body
      ).toEqual({ approve: false })
    )
  })

  it('shows the waiting list to others without decision buttons', async () => {
    server(['fees.view', 'fees.manage'])
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: /Waiting/ }))
    expect(
      await screen.findByText('MAIN-000009', { exact: false })
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: /Keep the extra money/ })
    ).not.toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Approve' })
    ).not.toBeInTheDocument()
  })

  it('shows the fee lock to others without letting them change it', async () => {
    server(['fees.view', 'fees.manage'])
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Fee setup' }))
    expect(
      await screen.findByRole('checkbox', {
        name: 'Hold results when fees are overdue',
      })
    ).toBeDisabled()
    expect(screen.getByLabelText('Overdue amount allowed')).toBeDisabled()
    expect(
      screen.queryByRole('button', { name: 'Save fee lock' })
    ).not.toBeInTheDocument()
  })

  it('lets the owner turn the fee lock on and shows when results are held', async () => {
    const calls = server(['fees.view'], true, { locked: true })
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Fee setup' }))
    await userEvent.click(
      await screen.findByRole('checkbox', {
        name: 'Hold results when fees are overdue',
      })
    )
    const minimum = screen.getByLabelText('Overdue amount allowed')
    await userEvent.clear(minimum)
    await userEvent.type(minimum, '5,00')
    await userEvent.click(screen.getByRole('button', { name: 'Save fee lock' }))
    expect(
      await screen.findByText('Write an amount, like 500.00 (no commas).')
    ).toBeInTheDocument()
    await userEvent.clear(minimum)
    await userEvent.type(minimum, '500')
    await userEvent.click(screen.getByRole('button', { name: 'Save fee lock' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/lock' && c.method === 'PUT')?.body
      ).toEqual({ on: true, minimum: '500.00' })
    )

    await userEvent.click(screen.getByRole('tab', { name: 'Students' }))
    await openAminaFromTab()
    expect(await screen.findByText('Results held')).toBeInTheDocument()
  })
})

async function openAminaFromTab() {
  await userEvent.type(await screen.findByLabelText('Find a student'), 'ami')
  await userEvent.click(
    await screen.findByRole('button', { name: /Amina Otieno/ })
  )
}
