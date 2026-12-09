import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { commonSubjects, schoolTomorrow } from './helpers'

type Call = { path: string; method: string; body: unknown }

const item = (over: Record<string, unknown> = {}) => ({
  id: 'h1',
  title: 'Page 12, sums 1-10',
  details: 'Show your working.',
  subject: 'Mathematics',
  section: 'Grade 7 A',
  set_on: '2026-10-20',
  due_on: '2026-10-22',
  has_file: true,
  file_name: 'sums.pdf',
  by: 'Tom Teacher',
  can_delete: true,
  ...over,
})

const sections = [
  {
    id: 'a',
    name: 'Grade 7 A',
    subjects: [
      { id: 'fr', name: 'French' },
      { id: 'ma', name: 'Mathematics' },
    ],
  },
  { id: 'b', name: 'Grade 7 B', subjects: [{ id: 'ma', name: 'Mathematics' }] },
]

function server(permissions: string[], modules = ['homework', 'portal']) {
  const who = me()
  const person = {
    ...who,
    modules: [...modules, 'notifications'],
    access: { ...who.access, is_owner: false, permissions },
  }
  const calls: Call[] = []
  let list = [item()]
  let hour = 17
  mockApi((path, init) => {
    const method = init.method ?? 'GET'
    let body: unknown = null
    if (init.body instanceof FormData)
      body = [...init.body.entries()].map(([k, v]) => [
        k,
        typeof v === 'string' ? v : `file:${v.name}`,
      ])
    else if (init.body) body = JSON.parse(String(init.body)) as unknown
    calls.push({ path, method, body })
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/notifications/unread')
      return { status: 200, body: { unread: 0 } }
    if (path === '/notifications/preferences')
      return {
        status: 200,
        body: { school_channels: ['app'], push_key: '', data: [] },
      }
    if (path === '/homework?page=1')
      return { status: 200, body: { more: false, data: list } }
    if (path === '/homework/options') return { status: 200, body: { sections } }
    if (path === '/homework' && method === 'POST')
      return { status: 201, body: { count: 2 } }
    if (path === '/homework/h1' && method === 'DELETE') {
      list = []
      return { status: 200, body: { ok: true } }
    }
    if (path === '/homework/settings' && method === 'PUT') {
      hour = (body as { reminder_hour: number }).reminder_hour
      return { status: 200, body: { reminder_hour: hour } }
    }
    if (path === '/homework/settings')
      return { status: 200, body: { reminder_hour: hour } }
    if (path === '/homework/portal/amina')
      return {
        status: 200,
        body: {
          data: [
            item({
              id: 'old',
              title: 'Old essay',
              due_on: '2026-10-15',
              by: null,
            }),
            item({ id: 'h1', can_delete: false }),
          ],
        },
      }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

beforeEach(() => {
  // 20 October 2026, 12:00 in Addis Ababa (the test school's zone).
  vi.setSystemTime(new Date('2026-10-20T09:00:00Z'))
})

describe('homework helpers', () => {
  it('finds tomorrow in the school time zone, across midnight and month ends', () => {
    expect(schoolTomorrow('Africa/Addis_Ababa')).toBe('2026-10-21')
    // 22:30 UTC on 31 October is already 1 November in Addis Ababa.
    expect(
      schoolTomorrow('Africa/Addis_Ababa', new Date('2026-10-31T22:30:00Z'))
    ).toBe('2026-11-02')
    expect(
      schoolTomorrow('America/New_York', new Date('2026-12-31T23:30:00Z'))
    ).toBe('2027-01-01')
  })

  it('keeps only the subjects every chosen class has', () => {
    expect(commonSubjects(sections, [])).toEqual([])
    expect(commonSubjects(sections, ['a']).map((s) => s.name)).toEqual([
      'French',
      'Mathematics',
    ])
    expect(commonSubjects(sections, ['a', 'b']).map((s) => s.name)).toEqual([
      'Mathematics',
    ])
  })
})

describe('homework page', () => {
  it('lists homework and posts to two classes with the common subject', async () => {
    const calls = server(['homework.post'])
    renderApp('/homework')
    const list = await screen.findByRole('list', { name: 'Homework' })
    expect(within(list).getByText('Page 12, sums 1-10')).toBeInTheDocument()
    expect(
      within(list).getByText('Mathematics · Grade 7 A')
    ).toBeInTheDocument()
    expect(within(list).getByText('By Tom Teacher')).toBeInTheDocument()
    // Only managers set the reminder hour.
    expect(
      screen.queryByRole('region', { name: 'Reminder' })
    ).not.toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Post homework' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Post' }))
    expect(within(dialog).getByRole('alert')).toHaveTextContent(
      'Choose at least one class.'
    )
    await userEvent.click(
      await within(dialog).findByRole('checkbox', { name: 'Grade 7 A' })
    )
    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: 'Grade 7 B' })
    )
    expect(
      within(dialog).getByRole('combobox', { name: 'Subject' })
    ).toHaveTextContent('Mathematics')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Post' }))
    expect(within(dialog).getByRole('alert')).toHaveTextContent(
      'Write a title.'
    )

    await userEvent.type(within(dialog).getByLabelText('Title'), '  Sums  ')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Post' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/homework' && c.method === 'POST')?.body
      ).toEqual([
        ['sections[]', 'a'],
        ['sections[]', 'b'],
        ['subject', 'ma'],
        ['title', 'Sums'],
        ['details', ''],
        ['due_on', '2026-10-21'],
      ])
    )
    expect(
      await screen.findByText('Homework posted to 2 classes.')
    ).toBeVisible()
    await waitFor(() =>
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    )
  })

  it('posts with no subject when chosen', async () => {
    const calls = server(['homework.post'])
    renderApp('/homework')
    await userEvent.click(
      await screen.findByRole('button', { name: 'Post homework' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(
      await within(dialog).findByRole('checkbox', { name: 'Grade 7 A' })
    )
    await userEvent.click(
      within(dialog).getByRole('combobox', { name: 'Subject' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'No subject' })
    )
    await userEvent.type(within(dialog).getByLabelText('Title'), 'Read')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Post' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/homework' && c.method === 'POST')?.body
      ).toEqual([
        ['sections[]', 'a'],
        ['title', 'Read'],
        ['details', ''],
        ['due_on', '2026-10-21'],
      ])
    )
  })

  it('deletes after asking, and the manager sets the reminder hour', async () => {
    const calls = server(['homework.post', 'homework.manage'])
    renderApp('/homework')
    const reminder = await screen.findByRole('region', { name: 'Reminder' })
    await userEvent.click(within(reminder).getByRole('combobox'))
    await userEvent.click(await screen.findByRole('option', { name: '06:00' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/homework/settings' && c.method === 'PUT')
          ?.body
      ).toEqual({ reminder_hour: 6 })
    )

    await userEvent.click(screen.getByRole('button', { name: 'Delete' }))
    const confirm = await screen.findByRole('alertdialog')
    await userEvent.click(
      within(confirm).getByRole('button', { name: 'Delete' })
    )
    expect(await screen.findByText('No homework yet.')).toBeVisible()
    expect(
      calls.some((c) => c.path === '/homework/h1' && c.method === 'DELETE')
    ).toBe(true)
  })
})

describe('homework in the portal', () => {
  it('shows what is coming first, then what is past due, without delete', async () => {
    server(['portal.view'])
    renderApp('/portal/homework/amina')
    const list = await screen.findByRole('list', { name: 'Homework' })
    const rows = within(list).getAllByRole('listitem')
    expect(
      rows.map((r) => within(r).getAllByText(/./)[0]?.textContent)
    ).toEqual(['Page 12, sums 1-10', 'Old essay'])
    expect(within(rows[1] as HTMLElement).getByText(/Past due/)).toBeVisible()
    expect(within(list).queryByRole('button', { name: 'Delete' })).toBeNull()
    expect(within(list).getAllByText('Mathematics')).toHaveLength(2)
    expect(within(list).queryByText(/Grade 7 A/)).toBeNull()
  })
})
