import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'

type Call = { path: string; method: string; body: unknown }

const plan = (over: Record<string, unknown> = {}) => ({
  id: 'p1',
  section: 'Grade 7 A',
  section_id: 'a',
  subject: 'Mathematics',
  subject_id: 'm',
  week_of: '2026-10-19',
  topic: 'Fractions',
  objectives: 'Add simple fractions.',
  activities: null,
  resources: null,
  assessment: null,
  status: 'returned',
  review_note: 'Add a group task.',
  reviewed_by: 'Grace Principal',
  by: 'Tom Teacher',
  own: true,
  ...over,
})

function server(permissions: string[], approval: boolean) {
  const who = me()
  const person = {
    ...who,
    modules: ['lessonplans', 'notifications'],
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
    if (path === '/lesson-plans/options')
      return {
        status: 200,
        body: {
          approval,
          reviews: permissions.includes('lessonplans.review'),
          this_week: '2026-10-19',
          sections: [
            {
              id: 'a',
              name: 'Grade 7 A',
              subjects: [{ id: 'm', name: 'Mathematics' }],
            },
          ],
        },
      }
    if (path.startsWith('/lesson-plans?all=1'))
      return {
        status: 200,
        body: {
          more: false,
          data: [
            plan({
              id: 'p9',
              status: 'submitted',
              own: false,
              review_note: null,
            }),
          ],
        },
      }
    if (path.startsWith('/lesson-plans?all=0'))
      return { status: 200, body: { more: false, data: [plan()] } }
    if (path === '/lesson-plans' && method === 'POST')
      return { status: 201, body: plan({ id: 'p2' }) }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

beforeEach(() => {
  vi.setSystemTime(new Date('2026-10-21T09:00:00Z'))
})

describe('lesson plans', () => {
  it('shows my plan with the note, sends it again and writes a new one', async () => {
    const calls = server(['lessonplans.write'], true)
    renderApp('/lesson-plans')
    const list = await screen.findByRole('list', { name: 'My plans' })
    expect(within(list).getByText('Needs changes')).toBeVisible()
    expect(
      within(list).getByText('Note from Grace Principal: Add a group task.')
    ).toBeVisible()
    await userEvent.click(
      within(list).getByRole('button', { name: 'Send for approval' })
    )
    await waitFor(() =>
      expect(calls.some((c) => c.path === '/lesson-plans/p1/submit')).toBe(true)
    )

    await userEvent.click(screen.getByRole('button', { name: 'New plan' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    expect(within(dialog).getByRole('alert')).toHaveTextContent(
      'Choose the class, subject and week, and write the topic.'
    )
    await userEvent.click(
      within(dialog).getByRole('combobox', { name: 'Class' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Grade 7 A' })
    )
    await userEvent.click(
      within(dialog).getByRole('combobox', { name: 'Subject' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Mathematics' })
    )
    await userEvent.type(within(dialog).getByLabelText('Topic'), 'Decimals')
    await userEvent.type(
      within(dialog).getByLabelText('Activities'),
      'Money game'
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/lesson-plans' && c.method === 'POST')
          ?.body
      ).toEqual({
        section: 'a',
        subject: 'm',
        week_of: '2026-10-19',
        topic: 'Decimals',
        objectives: '',
        activities: 'Money game',
        resources: '',
        assessment: '',
      })
    )
  })

  it('lets a reviewer send a plan back with a note', async () => {
    const calls = server(['lessonplans.write', 'lessonplans.review'], true)
    renderApp('/lesson-plans')
    await userEvent.click(await screen.findByRole('tab', { name: 'All plans' }))
    const list = await screen.findByRole('list', { name: 'All plans' })
    expect(within(list).getByText(/By Tom Teacher/)).toBeVisible()
    await userEvent.click(
      within(list).getByRole('button', { name: 'Look at it' })
    )
    const dialog = await screen.findByRole('dialog')
    expect(
      within(dialog).getByRole('button', { name: 'Send back' })
    ).toBeDisabled()
    await userEvent.type(
      within(dialog).getByLabelText(/Note to the teacher/),
      'More practice'
    )
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Send back' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/lesson-plans/p9/review')?.body
      ).toEqual({ approve: false, note: 'More practice' })
    )
  })

  it('hides approval when the school does not use it', async () => {
    server(['lessonplans.write'], false)
    renderApp('/lesson-plans')
    const list = await screen.findByRole('list', { name: 'My plans' })
    expect(
      within(list).queryByRole('button', { name: 'Send for approval' })
    ).toBeNull()
    expect(within(list).queryByText('Needs changes')).toBeNull()
  })
})
