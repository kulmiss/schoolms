import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { clearStored } from '@/lib/offline-store'

const categories = [
  { id: 'k1', kind: 'expense', name: 'Rent' },
  { id: 'k2', kind: 'expense', name: 'Food' },
  { id: 'k3', kind: 'income', name: 'Donations' },
]

const entry = {
  id: 'e1',
  kind: 'expense',
  category: { id: 'k1', name: 'Rent' },
  amount: '25000.00',
  happened_on: '2026-10-01',
  method: 'cash',
  reference: null,
  party: 'Landlord',
  note: null,
  has_bill: true,
  voided: null,
}

type Call = { path: string; method: string; body: unknown }

function server(permissions: string[]) {
  const who = me()
  const person = {
    ...who,
    modules: ['finance', 'fees'],
    access: { ...who.access, is_owner: false, permissions },
  }
  const calls: Call[] = []
  mockApi((path, init) => {
    const method = init.method ?? 'GET'
    let body: unknown = null
    if (init.body instanceof FormData)
      body = Object.fromEntries(
        [...init.body.entries()].map(([k, v]) => [
          k,
          typeof v === 'string' ? v : `file:${v.name}`,
        ])
      )
    else if (init.body) body = JSON.parse(String(init.body)) as unknown
    calls.push({ path, method, body })
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path.startsWith('/finance/entries') && method === 'GET')
      return {
        status: 200,
        body: {
          currency: 'KES',
          today: '2026-10-20',
          categories,
          count: 1,
          page: 1,
          per_page: 50,
          totals: { income: '0.00', expense: '25000.00' },
          data: [entry],
        },
      }
    if (path === '/finance/entries' && method === 'POST')
      return { status: 201, body: entry }
    if (path.startsWith('/finance/report'))
      return {
        status: 200,
        body: {
          from: '2026-09-01',
          to: '2026-10-20',
          months: ['2026-09', '2026-10'],
          sources: [
            {
              key: 'fees_received',
              label: 'fees.income.received',
              months: ['0.00', '60500.00'],
              total: '60500.00',
            },
          ],
          income: [],
          expenses: [
            { name: 'Rent', months: ['0.00', '25000.00'], total: '25000.00' },
          ],
          totals: {
            income: ['0.00', '60500.00'],
            expenses: ['0.00', '25000.00'],
            net: ['0.00', '35500.00'],
            income_total: '60500.00',
            expenses_total: '25000.00',
            net_total: '35500.00',
          },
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

describe('expenses and income', () => {
  it('records an expense with a bill, checking the amount and reference', async () => {
    const calls = server(['finance.view', 'finance.record', 'finance.void'])
    renderApp('/finance')
    expect(await screen.findByText('Landlord')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Add expense' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(within(dialog).getByLabelText('Amount'), '1,200')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    expect(
      await within(dialog).findByText(/Enter an amount above 0/)
    ).toBeInTheDocument()
    await userEvent.clear(within(dialog).getByLabelText('Amount'))
    await userEvent.type(within(dialog).getByLabelText('Amount'), '1200')
    await userEvent.click(
      within(dialog).getByRole('combobox', { name: 'Paid by' })
    )
    await userEvent.click(await screen.findByRole('option', { name: 'Bank' }))
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    expect(
      await within(dialog).findByText('Enter the reference.')
    ).toBeInTheDocument()
    await userEvent.type(
      within(dialog).getByLabelText('Bank or mobile money reference'),
      'TX1'
    )
    await userEvent.type(
      within(dialog).getByLabelText('Paid to (optional)'),
      ' Shop '
    )
    await userEvent.upload(
      within(dialog).getByLabelText('Photo or PDF of the bill (optional)'),
      new File(['%PDF'], 'bill.pdf', { type: 'application/pdf' })
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/finance/entries' && c.method === 'POST')
          ?.body
      ).toEqual({
        kind: 'expense',
        category: 'k1',
        amount: '1200.00',
        happened_on: '2026-10-20',
        method: 'bank',
        reference: 'TX1',
        party: 'Shop',
        bill: 'file:bill.pdf',
      })
    )
  })

  it('offers only income categories for other income', async () => {
    server(['finance.view', 'finance.record'])
    renderApp('/finance')
    await userEvent.click(
      await screen.findByRole('button', { name: 'Add other income' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(
      within(dialog).getByRole('combobox', { name: 'Category' })
    )
    expect(
      (await screen.findAllByRole('option')).map((o) => o.textContent)
    ).toEqual(['Donations'])
    expect(
      within(dialog).getByLabelText('Received from (optional)')
    ).toBeInTheDocument()
  })

  it('voids with a reason only', async () => {
    const calls = server(['finance.view', 'finance.record', 'finance.void'])
    renderApp('/finance')
    await userEvent.click(
      await screen.findByRole('button', { name: /Void Rent, .*25,000\.00/ })
    )
    const dialog = await screen.findByRole('alertdialog')
    const confirm = within(dialog).getByRole('button', { name: 'Void' })
    expect(confirm).toBeDisabled()
    await userEvent.type(within(dialog).getByLabelText('Reason'), 'Twice')
    await userEvent.click(confirm)
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/finance/entries/e1/void')?.body
      ).toEqual({
        reason: 'Twice',
      })
    )
  })

  it('shows the principal the log without record or void buttons', async () => {
    server(['finance.view'])
    renderApp('/finance')
    expect(await screen.findByText('Landlord')).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Add expense' })
    ).not.toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: /^Void / })
    ).not.toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Open the bill of Rent' })
    ).toBeInTheDocument()
  })

  it('shows income vs expenses per month with fees included', async () => {
    server(['finance.view'])
    renderApp('/finance')
    await userEvent.click(
      await screen.findByRole('tab', { name: 'Income vs expenses' })
    )
    const table = await screen.findByRole('table', {
      name: 'Income vs expenses',
    })
    expect(
      within(table).getByRole('row', { name: /Fees received/ })
    ).toHaveTextContent(/60,500\.00/)
    expect(
      within(table).getByRole('row', { name: /Left over/ })
    ).toHaveTextContent(/35,500\.00/)
    expect(screen.getByText(/left over .*35,500\.00/)).toBeInTheDocument()
  })
})
