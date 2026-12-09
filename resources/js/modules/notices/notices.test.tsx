import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

type Call = { path: string; method: string; body: unknown }

const options = (all: boolean) => ({
  all,
  classes: all
    ? [
        {
          id: 'c1',
          name: 'Grade 1',
          sections: [
            { id: 's1', name: 'A' },
            { id: 's2', name: 'B' },
          ],
        },
      ]
    : [{ id: 'c1', name: 'Grade 1', sections: [{ id: 's1', name: 'A' }] }],
  groups: all ? [{ id: 'g1', name: 'Football team' }] : [],
})

const detail = (manage: boolean) => ({
  id: 'n1',
  title: 'Sports day',
  excerpt: 'Sports day is on Friday.',
  body: 'Sports day is on Friday.\nCome at 8.',
  sent_at: '2026-10-20T07:00:00Z',
  from: 'Grace Principal',
  has_file: true,
  file_name: 'trip-form.pdf',
  to: ['Grade 1 A'],
  manage,
  stats: manage ? { recipients: 2, read: 1, reminded_at: null } : null,
})

function server(permissions: string[]) {
  const who = me()
  const person = {
    ...who,
    modules: ['notices', 'notifications'],
    access: { ...who.access, is_owner: false, permissions },
  }
  const calls: Call[] = []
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
    if (path.startsWith('/notifications?page='))
      return {
        status: 200,
        body: { unread: 0, page: 1, more: false, data: [] },
      }
    if (path === '/notices?page=1')
      return {
        status: 200,
        body: {
          unread: 1,
          more: false,
          data: [{ ...detail(false), read: false }],
        },
      }
    if (path === '/notices/sent?page=1')
      return {
        status: 200,
        body: {
          all: true,
          more: false,
          data: [{ ...detail(true), recipients: 2, read: 1 }],
        },
      }
    if (path === '/notices/options')
      return {
        status: 200,
        body: options(permissions.includes('notices.send_all')),
      }
    if (path.startsWith('/notices/parents'))
      return {
        status: 200,
        body: {
          data: [{ id: 'p1', name: 'Joe Kamau', children: ['Brian Otieno'] }],
        },
      }
    if (path === '/notices' && method === 'POST')
      return { status: 201, body: { id: 'n2', recipients: 3 } }
    if (path === '/notices/n1')
      return {
        status: 200,
        body: detail(permissions.includes('notices.view_all')),
      }
    if (path === '/notices/n1/readers')
      return {
        status: 200,
        body: {
          data: [
            { name: 'Joe Kamau', as: 'parent', read_at: null },
            {
              name: 'Mary Otieno',
              as: 'parent',
              read_at: '2026-10-20T08:00:00Z',
            },
          ],
        },
      }
    if (path === '/notices/n1/remind') return { status: 200, body: { sent: 1 } }
    if (path === '/notices/groups' && method === 'GET')
      return {
        status: 200,
        body: {
          data: [{ id: 'g1', name: 'Football team', students: 1, staff: 1 }],
        },
      }
    if (path === '/notices/groups/g1' && method === 'GET')
      return {
        status: 200,
        body: {
          id: 'g1',
          name: 'Football team',
          students: [{ id: 'st1', name: 'Chebet Otieno', number: 'S-1' }],
          staff: [],
        },
      }
    if (path.startsWith('/notices/groups/people'))
      return {
        status: 200,
        body: {
          students: [],
          staff: [{ id: 'm1', name: 'Ann Accountant' }],
        },
      }
    if (path === '/notices/groups/g1/members')
      return {
        status: 200,
        body: { id: 'g1', name: 'Football team', students: [], staff: [] },
      }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

describe('notices', () => {
  it('lists my notices, the new one marked, and opens one', async () => {
    server([])
    renderApp('/notices')
    const list = await screen.findByRole('list', { name: 'For me' })
    expect(within(list).getByText('New')).toBeInTheDocument()
    expect(
      within(list).getByText('Grace Principal · 10/02/2019 E.C. 10:00')
    ).toBeInTheDocument()
    // A parent cannot send.
    expect(
      screen.queryByRole('button', { name: 'New notice' })
    ).not.toBeInTheDocument()
    expect(screen.queryByRole('tab', { name: 'Sent' })).not.toBeInTheDocument()

    await userEvent.click(within(list).getByRole('link'))
    expect(
      await screen.findByRole('heading', { name: 'Sports day' })
    ).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Open the file' })).toBeVisible()
    // Not the sender: no read list.
    expect(screen.queryByText('Who read it')).not.toBeInTheDocument()
  })

  it('lets the office send to the whole school, a group and one parent, with a file', async () => {
    const calls = server([
      'notices.send',
      'notices.send_all',
      'notices.view_all',
    ])
    renderApp('/notices')
    await userEvent.click(
      await screen.findByRole('button', { name: 'New notice' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send' }))
    expect(
      within(dialog).getByText('Write a title and the notice.')
    ).toBeInTheDocument()

    await userEvent.type(within(dialog).getByLabelText('Title'), 'Sports day')
    await userEvent.type(within(dialog).getByLabelText('Notice'), 'On Friday.')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send' }))
    expect(
      within(dialog).getByText('Choose who gets the notice.')
    ).toBeInTheDocument()

    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: 'Whole school' })
    )
    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: 'Staff too (whole school)' })
    )
    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: 'Football team' })
    )
    await userEvent.type(within(dialog).getByLabelText('One parent'), 'Ka')
    await userEvent.click(
      await within(dialog).findByRole('button', {
        name: 'Joe Kamau (parent of Brian Otieno)',
      })
    )
    await userEvent.upload(
      within(dialog).getByLabelText('File (optional)'),
      new File(['%PDF'], 'trip.pdf', { type: 'application/pdf' })
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send' }))

    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/notices' && c.method === 'POST')?.body
      ).toEqual([
        ['title', 'Sports day'],
        ['body', 'On Friday.'],
        ['to_parents', '1'],
        ['to_students', '0'],
        ['to_staff', '1'],
        ['targets[0][kind]', 'school'],
        ['targets[1][kind]', 'group'],
        ['targets[1][id]', 'g1'],
        ['targets[2][kind]', 'parent'],
        ['targets[2][id]', 'p1'],
        ['file', 'file:trip.pdf'],
      ])
    )
    expect(await screen.findByText('Sent to 3 people.')).toBeInTheDocument()
  })

  it('shows a teacher only the sections they teach', async () => {
    const calls = server(['notices.send'])
    renderApp('/notices')
    await userEvent.click(
      await screen.findByRole('button', { name: 'New notice' })
    )
    const dialog = await screen.findByRole('dialog')
    expect(
      await within(dialog).findByText('You can send to the classes you teach.')
    ).toBeInTheDocument()
    expect(
      within(dialog).queryByRole('checkbox', { name: 'Whole school' })
    ).not.toBeInTheDocument()
    expect(
      within(dialog).queryByRole('checkbox', { name: 'Grade 1 B' })
    ).not.toBeInTheDocument()
    expect(
      screen.queryByRole('tab', { name: 'Groups' })
    ).not.toBeInTheDocument()

    await userEvent.type(within(dialog).getByLabelText('Title'), 'Homework')
    await userEvent.type(within(dialog).getByLabelText('Notice'), 'Read p. 4')
    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: 'Grade 1 A' })
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/notices' && c.method === 'POST')?.body
      ).toContainEqual(['targets[0][id]', 's1'])
    )
  })

  it('shows the sender who read it and sends again to the others', async () => {
    const calls = server(['notices.send', 'notices.view_all'])
    renderApp('/notices/n1')
    const readers = await screen.findByRole('table', { name: 'Who read it' })
    expect(within(readers).getByText('Not yet')).toBeInTheDocument()
    expect(screen.getByText('1 of 2 read')).toBeInTheDocument()
    await userEvent.click(
      screen.getByRole('button', {
        name: 'Send again to people who have not read it',
      })
    )
    expect(
      await screen.findByText('Sent again to 1 person.')
    ).toBeInTheDocument()
    expect(
      calls.some((c) => c.path === '/notices/n1/remind' && c.method === 'POST')
    ).toBe(true)
  })

  it('lets the office keep groups', async () => {
    const calls = server(['notices.send', 'notices.send_all'])
    renderApp('/notices')
    await userEvent.click(await screen.findByRole('tab', { name: 'Groups' }))
    const groups = await screen.findByRole('list', { name: 'Groups' })
    expect(within(groups).getByText('1 students · 1 staff')).toBeInTheDocument()
    await userEvent.click(
      within(groups).getByRole('button', { name: 'Change' })
    )
    const dialog = await screen.findByRole('dialog')
    const members = await within(dialog).findByRole('list', {
      name: 'People in the group',
    })
    await userEvent.click(
      within(members).getByRole('button', {
        name: 'Take Chebet Otieno (S-1) off',
      })
    )
    await userEvent.type(
      within(dialog).getByLabelText('Add students or staff (type 2 letters)'),
      'Ann'
    )
    await userEvent.click(
      await within(dialog).findByRole('button', {
        name: 'Ann Accountant (staff)',
      })
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/notices/groups/g1/members')?.body
      ).toEqual({ students: [], staff: ['m1'] })
    )
  })
})
