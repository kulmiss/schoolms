import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'

type Call = { path: string; method: string; body: unknown }

const categories = [
  { id: 'm1', kind: 'merit', name: 'Helping others', active: true },
  { id: 'i1', kind: 'incident', name: 'Late to class', active: true },
]

const row = {
  id: 'r1',
  kind: 'incident',
  category: 'Uniform',
  category_id: 'old',
  happened_on: '2026-10-19',
  details: 'No tie.',
  student: 'Brian Otieno',
  student_id: 's2',
  staff_note: 'Talked to him.',
  shared: false,
  tell_parents: false,
  told: false,
  by: 'Tom Teacher',
  can_change: true,
}

function server(permissions: string[], tell = true) {
  const who = me()
  const person = {
    ...who,
    modules: ['behaviour', 'portal', 'notifications'],
    access: { ...who.access, is_owner: false, permissions },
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
    if (path === '/behaviour/options')
      return {
        status: 200,
        body: {
          sections: [{ id: 'a', name: 'Grade 7 A' }],
          categories,
          tell_parents: tell,
        },
      }
    if (path === '/behaviour/sections/a/students')
      return {
        status: 200,
        body: {
          data: [
            { id: 's1', name: 'Amina Otieno' },
            { id: 's2', name: 'Brian Otieno' },
          ],
        },
      }
    if (path.startsWith('/behaviour?page=1'))
      return { status: 200, body: { more: false, data: [row] } }
    if (path === '/behaviour' && method === 'POST')
      return { status: 201, body: { count: 2 } }
    if (path === '/behaviour/settings')
      return { status: 200, body: { tell_parents: false } }
    if (path === '/behaviour/categories')
      return { status: 200, body: { data: categories } }
    if (path === '/behaviour/portal/amina')
      return {
        status: 200,
        body: {
          data: [
            {
              id: 'r2',
              kind: 'merit',
              category: 'Helping others',
              happened_on: '2026-10-20',
              details: 'Helped a new pupil.',
            },
          ],
        },
      }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

beforeEach(() => {
  vi.setSystemTime(new Date('2026-10-20T09:00:00Z'))
})

describe('behaviour', () => {
  it('writes a merit for two students and tells their parents', async () => {
    const calls = server(['behaviour.record'])
    renderApp('/behaviour')
    const list = await screen.findByRole('list', { name: 'Records' })
    expect(within(list).getByText('Brian Otieno · Uniform')).toBeInTheDocument()
    expect(within(list).getByText('Staff note: Talked to him.')).toBeVisible()
    // Teachers have no settings tab.
    expect(screen.queryByRole('tab', { name: 'Settings' })).toBeNull()

    await userEvent.click(screen.getByRole('button', { name: 'New record' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    expect(within(dialog).getByRole('alert')).toHaveTextContent(
      'Choose at least one student.'
    )
    await userEvent.click(
      within(dialog).getByRole('combobox', { name: 'Class' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Grade 7 A' })
    )
    await userEvent.click(
      await within(dialog).findByRole('checkbox', { name: 'Amina Otieno' })
    )
    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: 'Brian Otieno' })
    )
    await userEvent.click(
      within(dialog).getByRole('combobox', { name: 'Category' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Helping others' })
    )
    await userEvent.type(
      within(dialog).getByLabelText(
        'What happened (families see this if shared)'
      ),
      'Tidied the class.'
    )
    // Telling parents keeps the record shared.
    expect(
      within(dialog).getByRole('checkbox', { name: /Share with the family/ })
    ).toBeDisabled()
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/behaviour' && c.method === 'POST')?.body
      ).toEqual({
        students: ['s1', 's2'],
        category: 'm1',
        happened_on: '2026-10-20',
        details: 'Tidied the class.',
        staff_note: '',
        shared: true,
        tell_parents: true,
      })
    )
  })

  it('keeps a hidden category when changing an old record, and sends no alert when the school has it off', async () => {
    const calls = server(['behaviour.record'], false)
    renderApp('/behaviour')
    await userEvent.click(await screen.findByRole('button', { name: 'Change' }))
    const dialog = await screen.findByRole('dialog')
    expect(
      within(dialog).getByRole('combobox', { name: 'Category' })
    ).toHaveTextContent('Uniform')
    expect(
      within(dialog).queryByRole('checkbox', { name: 'Tell the parents now' })
    ).toBeNull()
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/behaviour/r1' && c.method === 'PUT')
          ?.body
      ).toEqual({
        category: 'old',
        happened_on: '2026-10-19',
        details: 'No tie.',
        staff_note: 'Talked to him.',
        shared: false,
        tell_parents: false,
      })
    )
  })

  it('lets leaders turn alerts on and hide a category', async () => {
    const calls = server(['behaviour.record', 'behaviour.manage'])
    renderApp('/behaviour')
    await userEvent.click(await screen.findByRole('tab', { name: 'Settings' }))
    await userEvent.click(
      await screen.findByRole('switch', {
        name: 'Tell parents about behaviour records',
      })
    )
    await waitFor(() =>
      expect(
        calls.find(
          (c) => c.path === '/behaviour/settings' && c.method === 'PUT'
        )?.body
      ).toEqual({ tell_parents: true })
    )
    const merits = screen
      .getByText('Helping others')
      .closest('li') as HTMLElement
    await userEvent.click(within(merits).getByRole('button', { name: 'Hide' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/behaviour/categories/m1')?.body
      ).toEqual({ name: 'Helping others', active: false })
    )
  })

  it('shows the family only what was shared', async () => {
    server(['portal.view'])
    renderApp('/portal/behaviour/amina')
    const list = await screen.findByRole('list', { name: 'Behaviour' })
    expect(within(list).getByText('Helping others')).toBeVisible()
    expect(within(list).getByText('Helped a new pupil.')).toBeVisible()
    expect(within(list).getByText('Merit')).toBeVisible()
  })
})
