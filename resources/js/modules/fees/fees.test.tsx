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
  types: [{ id: 'tui', name: 'Tuition', code: 'TUI', sort: 0 }],
  classes: [
    { id: 'g1', name: 'Grade 1', level: 'primary' },
    { id: 'g2', name: 'Grade 2', level: 'primary' },
  ],
  plans: [
    {
      id: 'p1',
      class: 'g1',
      type: 'tui',
      instalments: [
        { id: 'i1', name: 'Term 1', amount: '15000.00', due_on: '2026-09-05' },
      ],
      total: '15000.00',
    },
  ],
}

const payment = (voided = false) => ({
  id: 'p1',
  receipt_no: 'MAIN-000001',
  amount: '5000.00',
  method: 'cash',
  reference: null,
  paid_on: '2026-10-20',
  advance: '0.00',
  advance_status: null,
  voided: voided ? { at: '2026-10-20T10:00:00Z', reason: 'Wrong' } : null,
})

const account = (cancelled = false, payments: unknown[] = []) => ({
  currency: 'KES',
  today: '2026-10-20',
  payments,
  locked: false,
  credit: { balance: '0.00', reserved: '0.00' },
  refunds: [],
  discounts: [],
  student: {
    id: 's1',
    name: 'Amina Otieno',
    number: 'SUN-0001',
    status: 'active',
  },
  totals: {
    charged: cancelled ? '0.00' : '15000.00',
    discount: '0.00',
    paid: '0.00',
    balance: cancelled ? '0.00' : '15000.00',
    overdue: cancelled ? '0.00' : '15000.00',
  },
  charges: [
    {
      id: 'c1',
      year: '2026/2027',
      type: 'Tuition',
      description: 'Tuition · Term 1',
      amount: '15000.00',
      discount: '0.00',
      paid: '0.00',
      balance: cancelled ? '0.00' : '15000.00',
      due_on: '2026-09-05',
      moved: false,
      overdue: !cancelled,
      cancelled: cancelled
        ? { at: '2026-10-20T08:00:00Z', reason: 'Twice' }
        : null,
      by_hand: false,
    },
  ],
})

type Call = { path: string; method: string; body: unknown }

function server(permissions: string[], paid = false, voided = false) {
  const who = me()
  const person = {
    ...who,
    modules: ['fees'],
    access: { ...who.access, is_owner: false, permissions },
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
    if (path === '/fees/waiting')
      return {
        status: 200,
        body: { today: '2026-10-20', advances: [], refunds: [] },
      }
    if (path.startsWith('/fees/reminders'))
      return {
        status: 200,
        body: { day: '2026-10-20', schedule: [-7, 0, 7, 30], data: [] },
      }
    if (path === '/fees/lock')
      return { status: 200, body: { on: false, minimum: '0.00' } }
    if (path === '/fees/plans')
      return { status: 200, body: { ...setup, added: 4, kept: 1 } }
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
      return {
        status: 200,
        body: account(false, paid ? [payment(voided)] : []),
      }
    if (path === '/fees/charges/c1/cancel')
      return { status: 200, body: account(true) }
    if (path === '/fees/students/s1/payments')
      return {
        status: 201,
        body: { ...payment(), balance_after: '10000.00' },
      }
    if (path === '/fees/payments/p1/void')
      return { status: 200, body: payment(true) }
    return { status: 200, body: {} }
  })
  return calls
}

beforeEach(async () => {
  vi.setSystemTime(new Date('2026-10-20T09:00:00Z'))
  await clearStored()
})

describe('fees', () => {
  it('finds a student and shows the account in the school currency', async () => {
    server(['fees.view', 'fees.manage'])
    renderApp('/fees')
    await userEvent.type(await screen.findByLabelText('Find a student'), 'ami')
    await userEvent.click(
      await screen.findByRole('button', { name: /Amina Otieno/ })
    )
    expect(
      await screen.findByText('SUN-0001', { selector: 'p' })
    ).toBeInTheDocument()
    expect(screen.getAllByText(/15,000\.00/).length).toBeGreaterThanOrEqual(3)
    expect(screen.getByText('overdue')).toBeInTheDocument()
  })

  it('takes a payment: oldest first, or as the cashier chooses', async () => {
    const calls = server(['fees.view', 'fees.collect'])
    renderApp('/fees')
    await userEvent.type(await screen.findByLabelText('Find a student'), 'ami')
    await userEvent.click(
      await screen.findByRole('button', { name: /Amina Otieno/ })
    )
    await userEvent.click(
      await screen.findByRole('button', { name: 'Take payment' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(
      within(dialog).getByLabelText('Amount received'),
      '5000'
    )
    await userEvent.click(
      within(dialog).getByRole('combobox', { name: 'Paid by' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Mobile money' })
    )
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Save and make receipt' })
    )
    expect(
      await within(dialog).findByText('Enter the reference.')
    ).toBeInTheDocument()
    expect(calls.some((c) => c.path === '/fees/students/s1/payments')).toBe(
      false
    )

    await userEvent.type(
      within(dialog).getByLabelText('Bank or mobile money reference'),
      ' QK7 '
    )
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Save and make receipt' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/students/s1/payments')?.body
      ).toEqual({
        amount: '5000.00',
        method: 'mobile',
        reference: 'QK7',
        paid_on: '2026-10-20',
        note: null,
        split: null,
        extra: false,
      })
    )
    expect(
      await screen.findByText(/Receipt MAIN-000001: .*5,000\.00 received\./)
    ).toBeInTheDocument()
  })

  it('voids a receipt only with a reason, for people allowed to', async () => {
    const calls = server(['fees.view', 'fees.void'], true)
    renderApp('/fees')
    await userEvent.type(await screen.findByLabelText('Find a student'), 'ami')
    await userEvent.click(
      await screen.findByRole('button', { name: /Amina Otieno/ })
    )
    expect(await screen.findByText('MAIN-000001')).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Take payment' })
    ).not.toBeInTheDocument()
    await userEvent.click(
      screen.getByRole('button', { name: 'Void receipt MAIN-000001' })
    )
    const dialog = await screen.findByRole('alertdialog')
    const confirm = within(dialog).getByRole('button', { name: 'Void' })
    expect(confirm).toBeDisabled()
    await userEvent.type(
      within(dialog).getByLabelText('Reason'),
      'Wrong student'
    )
    await userEvent.click(confirm)
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/payments/p1/void')?.body
      ).toEqual({
        reason: 'Wrong student',
      })
    )
  })

  it('shows a void receipt without a void button', async () => {
    server(['fees.view', 'fees.void'], true, true)
    renderApp('/fees')
    await userEvent.type(await screen.findByLabelText('Find a student'), 'ami')
    await userEvent.click(
      await screen.findByRole('button', { name: /Amina Otieno/ })
    )
    expect(await screen.findByText('VOID')).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Void receipt MAIN-000001' })
    ).not.toBeInTheDocument()
  })

  it('cancels a charge only with a reason', async () => {
    const calls = server(['fees.view', 'fees.manage'])
    renderApp('/fees')
    await userEvent.type(await screen.findByLabelText('Find a student'), 'ami')
    await userEvent.click(
      await screen.findByRole('button', { name: /Amina Otieno/ })
    )
    await userEvent.click(
      await screen.findByRole('button', {
        name: 'Cancel charge: Tuition · Term 1',
      })
    )
    const dialog = await screen.findByRole('alertdialog')
    const confirm = within(dialog).getByRole('button', {
      name: 'Cancel charge',
    })
    expect(confirm).toBeDisabled()
    await userEvent.type(within(dialog).getByLabelText('Reason'), 'Twice')
    await userEvent.click(confirm)
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/charges/c1/cancel')?.body
      ).toEqual({
        reason: 'Twice',
      })
    )
    expect(await screen.findByText('cancelled')).toBeInTheDocument()
  })

  it('edits a plan, checks amounts and sends them exactly', async () => {
    const calls = server(['fees.view', 'fees.manage'])
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Fee setup' }))
    await userEvent.click(
      await screen.findByRole('button', {
        name: 'Change the plan for Grade 1 · Tuition',
      })
    )
    const dialog = await screen.findByRole('dialog')
    const amount = within(dialog).getByLabelText('Amount of part 1')
    await userEvent.clear(amount)
    await userEvent.type(amount, '15,000')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    expect(
      await within(dialog).findByText('Enter an amount like 1500.00.')
    ).toBeInTheDocument()
    expect(calls.some((c) => c.path === '/fees/plans')).toBe(false)

    await userEvent.clear(amount)
    await userEvent.type(amount, '15000.5')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(calls.find((c) => c.path === '/fees/plans')?.body).toEqual({
        year: 'y1',
        class: 'g1',
        type: 'tui',
        instalments: [
          {
            id: 'i1',
            name: 'Term 1',
            amount: '15000.50',
            due_on: '2026-09-05',
          },
        ],
      })
    )
    expect(
      await screen.findByText(
        '1 student already paid part: their amount stays as it was.'
      )
    ).toBeInTheDocument()
  })

  it('copies another class plan into an empty one', async () => {
    const calls = server(['fees.view', 'fees.manage'])
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Fee setup' }))
    await userEvent.click(
      await screen.findByRole('button', {
        name: 'Change the plan for Grade 2 · Tuition',
      })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(
      within(dialog).getByRole('combobox', { name: 'Copy from' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Grade 1' })
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(calls.find((c) => c.path === '/fees/plans')?.body).toEqual({
        year: 'y1',
        class: 'g2',
        type: 'tui',
        instalments: [
          {
            id: null,
            name: 'Term 1',
            amount: '15000.00',
            due_on: '2026-09-05',
          },
        ],
      })
    )
  })

  it('shows plans and accounts without buttons to people who may only look', async () => {
    server(['fees.view'])
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Fee setup' }))
    expect(await screen.findByText(/^Total \D*15,000\.00$/)).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: /Change the plan/ })
    ).not.toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Add fee type' })
    ).not.toBeInTheDocument()
  })
})
