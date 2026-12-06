import { me, mockApi, renderApp } from '@/test/render'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

const exam = (id: string, name: string, average: number) => ({
  id,
  name,
  term: 'Term 1',
  average,
  grade: 'B',
  pass: true,
  rank: null,
  subjects: [
    { name: 'Mathematics', percent: 80, grade: 'A', pass: true },
    { name: 'English', percent: 40, grade: 'E', pass: false },
  ],
})

function server(held = false) {
  const person = {
    ...me(),
    modules: ['portal', 'notifications'],
    access: { ...me().access, is_owner: false, permissions: ['portal.view'] },
  }
  const calls: string[] = []
  mockApi((path) => {
    calls.push(path)
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/notifications/unread')
      return { status: 200, body: { unread: 0 } }
    if (path === '/notifications/preferences')
      return {
        status: 200,
        body: { school_channels: ['app'], push_key: '', data: [] },
      }
    if (path === '/fees/portal/a')
      return {
        status: 200,
        body: {
          currency: 'ETB',
          name: 'Amina Otieno',
          owed: '44000.00',
          charges: [
            {
              description: 'Tuition · Term 1',
              due_on: '2026-09-05',
              amount: '15000.00',
              paid: '1000.00',
              balance: '14000.00',
              late: true,
            },
          ],
          payments: [
            {
              id: 'p1',
              receipt_no: 'MAIN-000001',
              amount: '1000.00',
              paid_on: '2026-10-20',
              method: 'cash',
              voided: false,
            },
            {
              id: 'p2',
              receipt_no: 'MAIN-000002',
              amount: '5.00',
              paid_on: '2026-10-20',
              method: 'cash',
              voided: true,
            },
          ],
        },
      }
    if (path.startsWith('/fees/portal/a/receipts/'))
      return { status: 200, body: new Blob(['%PDF']) }
    if (path === '/exams/portal/a')
      return {
        status: 200,
        body: held
          ? { held: true, exams: [], report_cards: [] }
          : {
              held: false,
              exams: [exam('e1', 'CAT 1', 62.5), exam('e2', 'End of term', 75)],
              report_cards: [
                { id: 'c1', period: 'Term 1 · 2026/2027', published_at: null },
              ],
            },
      }
    if (path.startsWith('/attendance/portal/a'))
      return {
        status: 200,
        body: {
          month: path.includes('month=') ? path.split('month=')[1] : '2026-10',
          totals: { present: 18, absent: 1, late: 2, excused: 0 },
          days: [
            {
              date: '2026-10-20',
              kind: 'absent',
              name: 'Absent',
              color: 'red',
            },
          ],
        },
      }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

describe('parent portal pages', () => {
  it('shows fees with late parts and gives receipts', async () => {
    const calls = server()
    renderApp('/portal/fees/a')
    const table = await screen.findByRole('table', { name: 'Fees' })
    expect(within(table).getByText('Late')).toBeVisible()
    const receipts = screen.getByRole('list', { name: 'Receipts' })
    expect(within(receipts).getByText('Cancelled')).toBeVisible()
    expect(within(receipts).getAllByRole('button')).toHaveLength(1)
    await userEvent.click(
      within(receipts).getByRole('button', { name: 'Receipt' })
    )
    await waitFor(() => expect(calls).toContain('/fees/portal/a/receipts/p1'))
  })

  it('shows results, a chart of averages with a hover label, and report cards', async () => {
    server()
    renderApp('/portal/results/a')
    const chart = await screen.findByRole('img', {
      name: 'Average, exam by exam',
    })
    // Hover the second exam's point (its larger hit area).
    const hits = chart.querySelectorAll('circle[fill="transparent"]')
    expect(hits).toHaveLength(2)
    fireEvent.mouseEnter(hits[1] as Element)
    expect(await screen.findByRole('status')).toHaveTextContent(
      'End of term: 75.0% · B'
    )
    const english = within(
      screen.getByRole('table', { name: 'Subjects in CAT 1' })
    ).getByText('E')
    expect(english).toHaveClass('text-destructive')
    expect(
      screen.getByRole('button', { name: 'Report card · Term 1 · 2026/2027' })
    ).toBeVisible()
  })

  it('says when results are held for fees', async () => {
    server(true)
    renderApp('/portal/results/a')
    expect(
      await screen.findByText('Results are held until the fees are paid.')
    ).toBeVisible()
    expect(screen.queryByRole('img')).not.toBeInTheDocument()
  })

  it('shows a month of attendance and moves to another month', async () => {
    const calls = server()
    renderApp('/portal/attendance/a')
    expect(
      await screen.findByText('Present 18 · Absent 1 · Late 2 · Excused 0')
    ).toBeVisible()
    expect(calls).toContain('/attendance/portal/a')
    const month = screen.getByLabelText('Month')
    expect(month).toHaveValue('2026-10')
    fireEvent.change(month, { target: { value: '2026-09' } })
    await waitFor(() =>
      expect(calls).toContain('/attendance/portal/a?month=2026-09')
    )
  })
})
