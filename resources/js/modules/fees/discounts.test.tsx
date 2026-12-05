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
  types: [
    { id: 'tui', name: 'Tuition', code: 'TUI', sort: 0 },
    { id: 'bus', name: 'Transport', code: 'BUS', sort: 1 },
  ],
  classes: [{ id: 'g1', name: 'Grade 1', level: 'primary' }],
  plans: [],
}

const charge = (id: string, description: string, late: boolean) => ({
  id,
  year: '2026/2027',
  type: late ? 'Late fee' : 'Tuition',
  description,
  amount: late ? '500.00' : '15000.00',
  discount: '0.00',
  paid: '0.00',
  balance: late ? '500.00' : '15000.00',
  due_on: '2026-09-05',
  moved: false,
  overdue: true,
  cancelled: null,
  by_hand: false,
  late_fee: late,
})

const account = {
  currency: 'KES',
  today: '2026-10-20',
  student: {
    id: 's1',
    name: 'Amina Otieno',
    number: 'SUN-0001',
    status: 'active',
  },
  totals: {
    charged: '15500.00',
    discount: '0.00',
    paid: '0.00',
    balance: '15500.00',
    overdue: '15500.00',
  },
  discounts: [
    {
      id: 'd1',
      name: 'Bursary',
      kind: 'percent',
      value: '50',
      types: [{ id: 'tui', name: 'Tuition' }],
      year: '2026/2027',
      reason: 'Need',
      ended: null,
    },
  ],
  payments: [],
  locked: false,
  credit: { balance: '0.00', reserved: '0.00' },
  refunds: [],
  charges: [
    charge('c1', 'Tuition · Term 1', false),
    charge('c2', 'Late fee · Tuition · Term 1', true),
  ],
}

const rules = {
  sibling: { second: '10', third: '15', fourth: '20', types: ['tui'] },
  late_fee: { kind: 'fixed', value: '500.00', grace_days: 7 },
}

type Call = { path: string; method: string; body: unknown }

function server(permissions: string[], owner = false) {
  const who = me()
  const person = {
    ...who,
    modules: ['fees', 'fees.discounts'],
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
    if (path === '/fees/rules') return { status: 200, body: rules }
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
    if (path.startsWith('/fees/rules/')) return { status: 200, body: rules }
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
              balance: '15500.00',
            },
          ],
        },
      }
    if (path === '/fees/students/s1') return { status: 200, body: account }
    if (path === '/fees/students/s1/discounts')
      return { status: 201, body: account.discounts[0] }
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
  await screen.findByText('Bursary')
}

beforeEach(async () => {
  vi.setSystemTime(new Date('2026-10-20T09:00:00Z'))
  await clearStored()
})

describe('discounts', () => {
  it('lets the principal give a discount, with checks', async () => {
    const calls = server(['fees.view', 'fees.discount'])
    await openAmina()
    await userEvent.click(
      screen.getByRole('button', { name: 'Give a discount' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(within(dialog).getByLabelText('Name'), 'Staff child')
    await userEvent.type(within(dialog).getByLabelText('Percent'), '12.345')
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Give a discount' })
    )
    expect(
      await within(dialog).findByText(
        'Use a percentage like 12.5 (at most 100).'
      )
    ).toBeInTheDocument()
    expect(
      within(dialog).getByText('Choose the fee types it is for.')
    ).toBeInTheDocument()

    await userEvent.clear(within(dialog).getByLabelText('Percent'))
    await userEvent.type(within(dialog).getByLabelText('Percent'), '12.5')
    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: 'Tuition' })
    )
    await userEvent.type(
      within(dialog).getByLabelText('Reason'),
      'Teacher child'
    )
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Give a discount' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/students/s1/discounts')?.body
      ).toEqual({
        year: 'y1',
        name: 'Staff child',
        kind: 'percent',
        value: '12.5',
        types: ['tui'],
        reason: 'Teacher child',
      })
    )
  })

  it('shows discounts without buttons to the accountant, who may waive late fees', async () => {
    const calls = server(['fees.view', 'fees.manage'])
    await openAmina()
    expect(
      screen.queryByRole('button', { name: 'Give a discount' })
    ).not.toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'End the discount Bursary' })
    ).not.toBeInTheDocument()

    await userEvent.click(
      screen.getByRole('button', {
        name: 'Waive the late fee: Late fee · Tuition · Term 1',
      })
    )
    const dialog = await screen.findByRole('alertdialog')
    await userEvent.type(
      within(dialog).getByLabelText('Reason'),
      'Parent was ill'
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Waive' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/charges/c2/waive')?.body
      ).toEqual({
        reason: 'Parent was ill',
      })
    )
  })

  it('lets only the owner change the sibling discount', async () => {
    server(['fees.view', 'fees.manage'])
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Fee setup' }))
    expect(await screen.findByLabelText('2nd child %')).toBeDisabled()
    expect(
      screen.getByText('Only the owner can change this.')
    ).toBeInTheDocument()
    expect(screen.getByLabelText('Days after due date')).toBeEnabled()
  })

  it('saves the sibling discount and late-fee rules', async () => {
    const calls = server([], true)
    renderApp('/fees')
    await userEvent.click(await screen.findByRole('tab', { name: 'Fee setup' }))
    const second = await screen.findByLabelText('2nd child %')
    await userEvent.clear(second)
    await userEvent.type(second, '12.5')
    await userEvent.click(screen.getByRole('checkbox', { name: 'Transport' }))
    await userEvent.click(
      screen.getByRole('button', { name: 'Save sibling discount' })
    )
    await waitFor(() =>
      expect(calls.find((c) => c.path === '/fees/rules/sibling')?.body).toEqual(
        {
          second: '12.5',
          third: '15',
          fourth: '20',
          types: ['tui', 'bus'],
        }
      )
    )

    const grace = screen.getByLabelText('Days after due date')
    await userEvent.clear(grace)
    await userEvent.type(grace, '14')
    await userEvent.click(
      screen.getByRole('button', { name: 'Save late fees' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/fees/rules/late-fee')?.body
      ).toEqual({
        kind: 'fixed',
        value: '500.00',
        grace_days: 14,
      })
    )
  })
})
