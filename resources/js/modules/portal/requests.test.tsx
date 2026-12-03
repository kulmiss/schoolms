import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it } from 'vitest'

type Call = { path: string; method: string; body: unknown }

const row = {
  id: 'r1',
  kind: 'letter',
  status: 'approved',
  student: { id: 'a', name: 'Amina Otieno' },
  parent: 'Mary Otieno',
  from: null,
  to: null,
  letter: 'Study letter',
  reason: 'For the embassy',
  note: 'Ready',
  asked_at: '2026-10-20T07:00:00Z',
  decided_at: '2026-10-20T08:00:00Z',
  has_letter: true,
}

function server(permissions: string[]) {
  const person = {
    ...me(),
    modules: ['portal', 'notifications'],
    access: { ...me().access, is_owner: false, permissions },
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
    if (path === '/notifications/unread')
      return { status: 200, body: { unread: 0 } }
    if (path === '/notifications/preferences')
      return {
        status: 200,
        body: { school_channels: ['app'], push_key: '', data: [] },
      }
    if (path === '/portal')
      return {
        status: 200,
        body: {
          children: [
            { id: 'a', name: 'Amina Otieno', number: 'S-1', place: null },
            { id: 'z', name: 'Zawadi Otieno', number: 'S-2', place: null },
          ],
          cards: [],
        },
      }
    if (path.startsWith('/portal/children/'))
      return { status: 200, body: { id: 'a', cards: [] } }
    if (path === '/portal/requests/mine')
      return { status: 200, body: { data: [row] } }
    if (path === '/portal/requests/options')
      return {
        status: 200,
        body: { letters: [{ id: 't1', name: 'Study letter' }] },
      }
    if (path === '/portal/requests' && method === 'POST')
      return { status: 201, body: { ...row, status: 'waiting' } }
    if (path.startsWith('/portal/requests?status=waiting'))
      return {
        status: 200,
        body: {
          more: false,
          data: [
            {
              ...row,
              kind: 'absence',
              status: 'waiting',
              from: '2026-10-22',
              to: '2026-10-22',
              letter: null,
              note: null,
              has_letter: false,
            },
          ],
        },
      }
    if (path === '/portal/requests/r1/decide') return { status: 200, body: row }
    if (path === '/portal/requests/r1/letter')
      return { status: 200, body: new Blob(['%PDF']) }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

describe('parent requests', () => {
  beforeEach(() => localStorage.clear())

  it('lets a parent ask for a letter for a child and download the issued one', async () => {
    const calls = server(['portal.view'])
    renderApp('/portal')
    const mine = await screen.findByRole('region', {
      name: 'Requests to the school',
    })
    expect(await within(mine).findByText('Approved')).toBeVisible()
    await userEvent.click(within(mine).getByRole('button', { name: 'Letter' }))
    await waitFor(() =>
      expect(calls.map((c) => c.path)).toContain('/portal/requests/r1/letter')
    )

    await userEvent.click(
      within(mine).getByRole('button', { name: 'Ask the school' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.selectOptions(within(dialog).getByLabelText('Child'), 'z')
    await userEvent.click(
      await within(dialog).findByRole('radio', { name: 'A letter' })
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send' }))
    expect(within(dialog).getByText('Write the reason.')).toBeVisible()
    await userEvent.selectOptions(
      within(dialog).getByLabelText('Letter type'),
      't1'
    )
    await userEvent.type(within(dialog).getByLabelText('Why? (short)'), 'Visa')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/portal/requests' && c.method === 'POST')
          ?.body
      ).toEqual({
        student: 'z',
        kind: 'letter',
        from: null,
        to: null,
        reason: 'Visa',
        template: 't1',
      })
    )
  })

  it('lets the office approve an absence with a note', async () => {
    const calls = server(['portal.view', 'portal.requests'])
    renderApp('/portal/requests')
    const list = await screen.findByRole('list', { name: 'Parent requests' })
    expect(await within(list).findByText('For the embassy')).toBeVisible()
    await userEvent.type(
      within(list).getByLabelText('Answer (optional)'),
      'Get well soon'
    )
    await userEvent.click(within(list).getByRole('button', { name: 'Approve' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/portal/requests/r1/decide')?.body
      ).toEqual({ approve: true, note: 'Get well soon' })
    )
    expect(await screen.findByText('Answered.')).toBeVisible()
  })
})
