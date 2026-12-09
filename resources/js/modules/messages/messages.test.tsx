import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

type Call = { path: string; method: string; body: unknown }

const info = (who: 'parent' | 'office', open = true) => ({
  parent: who === 'parent',
  office: who === 'office',
  teacher: false,
  view_all: who === 'office',
  teachers_on: true,
  hours: { days: [1, 2, 3, 4, 5], from: '08:00', to: '16:00', open_now: open },
})

const thread = {
  id: 'c1',
  subject: 'Bus times',
  parent: 'Mary Otieno',
  school_side: 'The office',
  to_office: true,
  student: 'Amina Otieno',
  last_message_at: '2026-10-20T07:00:00Z',
  mine: true,
  can_reply: true,
  messages: [
    {
      id: 1,
      from: 'Mary Otieno',
      mine: true,
      body: 'When does the bus leave?',
      at: '2026-10-20T07:00:00Z',
    },
  ],
}

function server(
  who: 'parent' | 'office',
  permissions: string[] = [],
  open = true
) {
  const person = {
    ...me(),
    modules: ['messages', 'notifications'],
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
    if (path === '/messages/info') return { status: 200, body: info(who, open) }
    if (path.startsWith('/messages?page=1'))
      return {
        status: 200,
        body: {
          more: false,
          data: path.includes('all=1')
            ? [
                { ...thread, unread: false },
                {
                  ...thread,
                  id: 'c2',
                  subject: 'Homework',
                  school_side: 'Tom Teacher',
                  unread: false,
                },
              ]
            : [{ ...thread, unread: true }],
        },
      }
    if (path === '/messages/contacts')
      return {
        status: 200,
        body: {
          children: [{ id: 'st1', name: 'Amina Otieno' }],
          teachers: [{ id: 'm1', name: 'Tom Teacher', children: ['st1'] }],
          parents: [],
        },
      }
    if (path === '/messages' && method === 'POST')
      return { status: 201, body: { id: 'c1' } }
    if (path === '/messages/c1') return { status: 200, body: thread }
    if (path === '/messages/c1/reply')
      return {
        status: 200,
        body: {
          ...thread,
          messages: [
            ...thread.messages,
            {
              id: 2,
              from: 'Mary Otieno',
              mine: true,
              body: 'Thanks',
              at: '2026-10-20T07:05:00Z',
            },
          ],
        },
      }
    if (path === '/messages/settings' && method === 'GET')
      return {
        status: 200,
        body: {
          parent_teacher: false,
          days: [1, 2, 3, 4, 5],
          from: '08:00',
          to: '16:00',
        },
      }
    if (path === '/messages/settings' && method === 'PUT')
      return { status: 200, body: calls.at(-1)?.body }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

describe('messages', () => {
  it('shows a parent the leadership note and the office hours when closed', async () => {
    server('parent', [], false)
    renderApp('/messages')
    expect(
      await screen.findByText('Messages may be seen by school leadership.')
    ).toBeInTheDocument()
    expect(
      screen.getByText(
        'The office answers Mon, Tue, Wed, Thu, Fri, 08:00–16:00. You can write now; we answer when the office opens.'
      )
    ).toBeInTheDocument()
    const list = await screen.findByRole('list', { name: 'My conversations' })
    expect(within(list).getByText('New')).toBeInTheDocument()
    expect(
      screen.queryByRole('tab', { name: 'All conversations' })
    ).not.toBeInTheDocument()
  })

  it('lets a parent write to a teacher about a child', async () => {
    const calls = server('parent')
    renderApp('/messages')
    await userEvent.click(
      await screen.findByRole('button', { name: 'New message' })
    )
    const dialog = await screen.findByRole('dialog')
    expect(
      within(dialog).getByRole('radio', { name: 'The office' })
    ).toBeChecked()
    await userEvent.click(
      await within(dialog).findByRole('radio', {
        name: 'Tom Teacher (teacher of Amina Otieno)',
      })
    )
    await userEvent.selectOptions(
      within(dialog).getByLabelText('About (optional)'),
      'st1'
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send' }))
    expect(
      within(dialog).getByText('Write a subject and a message.')
    ).toBeInTheDocument()
    await userEvent.type(within(dialog).getByLabelText('Subject'), 'Homework')
    await userEvent.type(within(dialog).getByLabelText('Message'), 'Page 4?')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/messages' && c.method === 'POST')?.body
      ).toEqual({
        to: 'teacher',
        id: 'm1',
        student: 'st1',
        subject: 'Homework',
        body: 'Page 4?',
      })
    )
    // It opens the new conversation.
    expect(
      await screen.findByRole('heading', { name: 'Bus times' })
    ).toBeInTheDocument()
  })

  it('shows the conversation and sends an answer', async () => {
    const calls = server('parent')
    renderApp('/messages/c1')
    const list = await screen.findByRole('list', { name: 'Messages' })
    expect(
      within(list).getByText('When does the bus leave?')
    ).toBeInTheDocument()
    await userEvent.type(screen.getByLabelText('Your answer'), 'Thanks')
    await userEvent.click(screen.getByRole('button', { name: 'Send' }))
    expect(await within(list).findByText('Thanks')).toBeInTheDocument()
    expect(calls.find((c) => c.path === '/messages/c1/reply')?.body).toEqual({
      body: 'Thanks',
    })
    expect(screen.getByLabelText('Your answer')).toHaveValue('')
  })

  it('lets leadership see all conversations and set office hours', async () => {
    const calls = server('office', [
      'messages.office',
      'messages.view_all',
      'messages.manage',
    ])
    renderApp('/messages')
    await userEvent.click(
      await screen.findByRole('tab', { name: 'All conversations' })
    )
    const all = await screen.findByRole('list', { name: 'All conversations' })
    expect(
      within(all).getByText(/Mary Otieno ↔ Tom Teacher/)
    ).toBeInTheDocument()

    await userEvent.click(screen.getByRole('tab', { name: 'Settings' }))
    await userEvent.click(
      await screen.findByRole('switch', {
        name: 'Parents and teachers may write to each other (teachers: only parents of their students)',
      })
    )
    await userEvent.click(screen.getByRole('checkbox', { name: 'Sat' }))
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/messages/settings' && c.method === 'PUT')
          ?.body
      ).toEqual({
        parent_teacher: true,
        days: [1, 2, 3, 4, 5, 6],
        from: '08:00',
        to: '16:00',
      })
    )
  })
})
