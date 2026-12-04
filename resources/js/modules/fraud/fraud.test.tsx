import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

const alerts = [
  {
    id: 'a2',
    kind: 'mark_change',
    who: 'Tom Teacher',
    label: 'CAT 1 · Mathematics · Amina',
    details: { points: 35.5, limit: 20, pass_fail: 0 },
    at: '2026-10-20T07:00:00+00:00',
    seen: false,
  },
  {
    id: 'a1',
    kind: 'many_voids',
    who: 'Cara Cashier',
    label: 'R-3',
    details: { count: 3, limit: 3 },
    at: '2026-10-19T07:00:00+00:00',
    seen: true,
  },
]

function server(calls: { path: string; method: string; body: unknown }[]) {
  let unseen = 1
  mockApi((path, init) => {
    const method = init?.method ?? 'GET'
    calls.push({
      path,
      method,
      body: init?.body ? JSON.parse(String(init.body)) : null,
    })
    if (path === '/auth/session')
      return {
        status: 200,
        body: { me: me({ modules: ['fraud', 'notifications'] }) },
      }
    if (path === '/notifications/unread')
      return { status: 200, body: { unread: 0 } }
    if (path.startsWith('/fraud/alerts?'))
      return {
        status: 200,
        body: {
          unseen,
          data: alerts.map((a) => ({
            ...a,
            seen: a.id === 'a1' || unseen === 0,
          })),
          meta: { page: 1, pages: 1, total: 2 },
        },
      }
    if (path === '/fraud/alerts/a2/seen') {
      unseen = 0
      return { status: 200, body: { ...alerts[0], seen: true } }
    }
    if (path === '/fraud/settings' && method === 'GET')
      return {
        status: 200,
        body: { mark_points: 20, deletions_per_hour: 10, voids_per_day: 3 },
      }
    if (path === '/fraud/settings' && method === 'PUT') {
      const body = JSON.parse(String(init?.body))
      if (body.mark_points > 100)
        return {
          status: 422,
          body: {
            message: 'The mark points may not be greater than 100.',
            errors: {
              mark_points: ['The mark points may not be greater than 100.'],
            },
          },
        }
      return { status: 200, body }
    }
    return { status: 404, body: {} }
  })
}

describe('fraud alerts page', () => {
  it('lists alerts in plain words, marks one seen and saves the limits', async () => {
    const calls: { path: string; method: string; body: unknown }[] = []
    server(calls)
    renderApp('/fraud')

    expect(
      await screen.findByText(
        'Tom Teacher approved a change of a published mark by 35.5 points: CAT 1 · Mathematics · Amina'
      )
    ).toBeInTheDocument()
    expect(
      screen.getByText('Cara Cashier voided 3 receipts in one day')
    ).toBeInTheDocument()
    expect(screen.getByText('1 new')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Mark as seen' }))
    await waitFor(() =>
      expect(screen.queryByText('1 new')).not.toBeInTheDocument()
    )
    expect(
      calls.some(
        (c) => c.path === '/fraud/alerts/a2/seen' && c.method === 'POST'
      )
    ).toBe(true)

    const points = await screen.findByLabelText(
      'A published mark changes by more than (points of 100)'
    )
    expect(points).toHaveValue(20)
    await userEvent.clear(points)
    await userEvent.type(points, '150')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    expect(
      await screen.findByText('The mark points may not be greater than 100.', {
        selector: 'p',
      })
    ).toBeInTheDocument()
    expect(points).toHaveAttribute('aria-invalid', 'true')

    await userEvent.clear(points)
    await userEvent.type(points, '15')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(calls.filter((c) => c.method === 'PUT').at(-1)?.body).toEqual({
        mark_points: 15,
        deletions_per_hour: 10,
        voids_per_day: 3,
      })
    )
    await waitFor(() =>
      expect(
        within(document.body).queryByText(
          'The mark points may not be greater than 100.',
          { selector: 'p' }
        )
      ).not.toBeInTheDocument()
    )
  })
})
