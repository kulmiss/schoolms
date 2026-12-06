import { me, mockApi, renderApp } from '@/test/render'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'

type Call = { path: string; method: string; body: unknown }

const slip = (over: Record<string, unknown> = {}) => ({
  id: 's1',
  name: 'Tom Teacher',
  job_title: 'Maths teacher',
  basic: '50000.00',
  leave_days: 2,
  extra_days: 0,
  missing_checkins: 0,
  absence_cut: '4761.90',
  lines: [],
  gross: '45238.10',
  deductions: '0.00',
  net: '45238.10',
  ...over,
})

function server(owner: boolean, status: 'draft' | 'approved' = 'draft') {
  const who = me()
  const person = {
    ...who,
    modules: ['payroll', 'notifications'],
    access: {
      ...who.access,
      is_owner: owner,
      permissions: owner ? [] : ['payroll.own'],
    },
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
    const run = {
      id: 'r1',
      year: 2026,
      month: 10,
      name: 'October 2026',
      period_from: '2026-10-01',
      period_to: '2026-10-31',
      working_days: 21,
      status,
      people: 2,
      gross: '45238.10',
      deductions: '0.00',
      net: '45238.10',
      approved_at: null,
    }
    if (path === '/payroll/runs' && method === 'GET')
      return {
        status: 200,
        body: {
          currency: 'KES',
          calendar: 'gregorian',
          this_month: { year: 2026, month: 10 },
          data: [run],
        },
      }
    if (path === '/payroll/runs' && method === 'POST')
      return { status: 201, body: { id: 'r1' } }
    if (path === '/payroll/runs/r1')
      return {
        status: 200,
        body: {
          ...run,
          slips: [
            slip(),
            slip({ id: 's2', name: 'Ann Accountant', net: '-10.00' }),
          ],
        },
      }
    if (path === '/payroll/items')
      return {
        status: 200,
        body: {
          currency: 'KES',
          data: [
            {
              id: 'h',
              name: 'Housing',
              kind: 'allowance',
              method: 'fixed',
              value: '5000.00',
              cap: null,
              for_everyone: false,
              active: true,
            },
            {
              id: 'p',
              name: 'Pension',
              kind: 'deduction',
              method: 'basic',
              value: '5',
              cap: '2000.00',
              for_everyone: true,
              active: true,
            },
          ],
        },
      }
    if (path === '/payroll/staff')
      return {
        status: 200,
        body: {
          currency: 'KES',
          data: [
            {
              id: 'm1',
              name: 'Tom Teacher',
              job_title: null,
              basic: null,
              on_payroll: false,
              items: [],
            },
          ],
        },
      }
    if (path === '/payroll/mine')
      return {
        status: 200,
        body: { currency: 'KES', data: [{ ...slip(), month: 'October 2026' }] },
      }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

beforeEach(() => {
  vi.setSystemTime(new Date('2026-10-20T09:00:00Z'))
})

describe('payroll', () => {
  it('opens a month, adds unpaid days and approves', async () => {
    const calls = server(true)
    renderApp('/payroll')
    const months = await screen.findByRole('list', { name: 'Months' })
    await userEvent.click(within(months).getByRole('button', { name: 'Open' }))
    const table = await screen.findByRole('table', { name: 'October 2026' })
    expect(within(table).getAllByText('2 from leave')).toHaveLength(2)
    // A negative net shows in red text and needs fixing before approval.
    expect(within(table).getByText('−KES 10.00')).toBeVisible()

    const days = within(table).getByRole('textbox', {
      name: 'Days you add for Tom Teacher',
    })
    await userEvent.clear(days)
    await userEvent.type(days, '1')
    fireEvent.blur(days)
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/payroll/payslips/s1')?.body
      ).toEqual({ extra_days: 1 })
    )

    await userEvent.click(
      screen.getByRole('button', { name: 'Approve and lock' })
    )
    await userEvent.click(
      within(await screen.findByRole('alertdialog')).getByRole('button', {
        name: 'Approve and lock',
      })
    )
    await waitFor(() =>
      expect(calls.some((c) => c.path === '/payroll/runs/r1/approve')).toBe(
        true
      )
    )
  })

  it('makes a month from this month', async () => {
    const calls = server(true)
    renderApp('/payroll')
    await userEvent.click(
      await screen.findByRole('button', { name: "Make a month's payroll" })
    )
    const dialog = await screen.findByRole('dialog')
    expect(
      within(dialog).getByRole('combobox', { name: 'Month' })
    ).toHaveTextContent('October')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Make' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/payroll/runs' && c.method === 'POST')
          ?.body
      ).toEqual({ year: 2026, month: 10 })
    )
  })

  it('sets a person’s pay with an allowance of their own', async () => {
    const calls = server(true)
    renderApp('/payroll')
    await userEvent.click(await screen.findByRole('tab', { name: 'Staff pay' }))
    await userEvent.click(
      await screen.findByRole('button', { name: 'Set pay' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(
      within(dialog).getByLabelText('Basic monthly pay'),
      '50000'
    )
    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: 'Housing' })
    )
    await userEvent.type(
      within(dialog).getByRole('textbox', { name: /Own amount or %.*Housing/ }),
      '6000'
    )
    // Pension is for everyone; leave it out for this person.
    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: /Pension/ })
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(calls.find((c) => c.path === '/payroll/staff/m1')?.body).toEqual({
        basic: '50000',
        on_payroll: true,
        items: [
          { item: 'h', excluded: false, value: '6000' },
          { item: 'p', excluded: true, value: null },
        ],
      })
    )
  })

  it('shows staff their own payslips', async () => {
    server(false, 'approved')
    renderApp('/payslips')
    const list = await screen.findByRole('list', { name: 'My payslips' })
    expect(within(list).getByText('October 2026')).toBeVisible()
    expect(within(list).getByText('Net pay KES 45,238.10')).toBeVisible()
  })
})
