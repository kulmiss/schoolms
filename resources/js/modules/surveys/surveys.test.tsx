import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'

type Call = { path: string; method: string; body: unknown }

const draft = {
  id: 'v1',
  title: 'School lunch',
  anonymous: true,
  closes_on: '2026-10-27',
  sent_at: null,
  open: false,
  to: ['Grade 7'],
  recipients: 0,
  answered: 0,
}

function server(permissions: string[]) {
  const who = me()
  const person = {
    ...who,
    modules: ['surveys', 'portal', 'notifications'],
    access: { ...who.access, is_owner: false, permissions },
  }
  const calls: Call[] = []
  let answered = false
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
    if (path === '/surveys?page=1')
      return {
        status: 200,
        body: {
          more: false,
          data: [
            draft,
            {
              ...draft,
              id: 'v2',
              title: 'Sports day',
              sent_at: '2026-10-19T07:00:00Z',
              open: true,
              recipients: 4,
              answered: 2,
            },
          ],
        },
      }
    if (path === '/surveys/options')
      return {
        status: 200,
        body: {
          classes: [
            {
              id: 'c7',
              name: 'Grade 7',
              sections: [
                { id: 'a', name: 'Grade 7 A' },
                { id: 'b', name: 'Grade 7 B' },
              ],
            },
          ],
        },
      }
    if (path === '/surveys' && method === 'POST')
      return { status: 201, body: { ...draft, id: 'v3' } }
    if (path === '/surveys/v1/send') return { status: 200, body: { sent: 3 } }
    if (path === '/surveys/v2/results')
      return {
        status: 200,
        body: {
          anonymous: true,
          recipients: 4,
          answered: 2,
          responses: null,
          questions: [
            {
              id: 1,
              kind: 'one',
              text: 'Will you come?',
              answered: 2,
              choices: [
                { text: 'Yes', count: 2 },
                { text: 'No', count: 0 },
              ],
            },
            {
              id: 2,
              kind: 'rating',
              text: 'How was last year?',
              answered: 2,
              average: 4.5,
              counts: [0, 0, 0, 1, 1],
            },
            {
              id: 3,
              kind: 'text',
              text: 'Ideas?',
              answered: 1,
              texts: ['A relay race'],
            },
          ],
        },
      }
    if (path === '/surveys/v2/form')
      return {
        status: 200,
        body: {
          id: 'v2',
          title: 'Sports day',
          intro: null,
          anonymous: true,
          closes_on: '2026-10-27',
          open: true,
          answered,
          questions: [
            {
              id: 1,
              kind: 'one',
              text: 'Will you come?',
              choices: ['Yes', 'No'],
              required: true,
            },
            {
              id: 2,
              kind: 'many',
              text: 'Which events?',
              choices: ['Run', 'Jump', 'Swim'],
              required: false,
            },
            {
              id: 3,
              kind: 'rating',
              text: 'How was last year?',
              choices: null,
              required: true,
            },
            {
              id: 4,
              kind: 'text',
              text: 'Ideas?',
              choices: null,
              required: false,
            },
          ],
        },
      }
    if (path === '/surveys/v2/answer') {
      answered = true
      return { status: 200, body: { ok: true } }
    }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

beforeEach(() => {
  vi.setSystemTime(new Date('2026-10-20T09:00:00Z'))
})

describe('surveys for the office', () => {
  it('makes a survey for one section with two questions', async () => {
    const calls = server(['surveys.manage'])
    renderApp('/surveys')
    const list = await screen.findByRole('list', { name: 'Surveys' })
    expect(within(list).getByText('Not sent')).toBeInTheDocument()
    expect(within(list).getByText(/2 of 4 answered/)).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'New survey' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(within(dialog).getByLabelText('Title'), 'Uniform')
    await userEvent.click(
      await within(dialog).findByRole('checkbox', { name: 'Grade 7 B' })
    )
    await userEvent.type(
      within(dialog).getByLabelText('Text of question 1'),
      'Which colour?'
    )
    await userEvent.type(
      within(dialog).getByLabelText('Choices of question 1 (one per line)'),
      'Blue{enter}{enter}Green '
    )
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Add a question' })
    )
    await userEvent.type(
      within(dialog).getByLabelText('Text of question 2'),
      'Happy with the price?'
    )
    await userEvent.click(
      within(dialog).getByRole('switch', { name: /Anonymous/ })
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/surveys' && c.method === 'POST')?.body
      ).toEqual({
        title: 'Uniform',
        intro: '',
        anonymous: false,
        closes_on: '2026-10-27',
        targets: [{ kind: 'section', id: 'b' }],
        questions: [
          {
            kind: 'one',
            text: 'Which colour?',
            choices: ['Blue', 'Green'],
            required: true,
          },
          {
            kind: 'rating',
            text: 'Happy with the price?',
            choices: null,
            required: false,
          },
        ],
      })
    )
  })

  it('sends after asking, and shows anonymous totals', async () => {
    const calls = server(['surveys.manage'])
    renderApp('/surveys')
    const list = await screen.findByRole('list', { name: 'Surveys' })
    await userEvent.click(within(list).getByRole('button', { name: 'Send' }))
    await userEvent.click(
      within(await screen.findByRole('alertdialog')).getByRole('button', {
        name: 'Send',
      })
    )
    expect(await screen.findByText('Sent to 3 parents.')).toBeVisible()
    expect(
      calls.some((c) => c.path === '/surveys/v1/send' && c.method === 'POST')
    ).toBe(true)

    await userEvent.click(within(list).getByRole('button', { name: 'Answers' }))
    const dialog = await screen.findByRole('dialog')
    expect(await within(dialog).findByText('Average 4.5 of 5')).toBeVisible()
    expect(within(dialog).getByText('A relay race')).toBeVisible()
    expect(within(dialog).queryByText('Answers with names')).toBeNull()
  })
})

describe('a parent answers', () => {
  it('needs the required answers, then sends once', async () => {
    const calls = server(['portal.view'])
    renderApp('/portal/surveys/v2')
    expect(
      await screen.findByText(
        'This survey is anonymous: the school sees only totals.'
      )
    ).toBeVisible()
    await userEvent.click(screen.getByRole('radio', { name: 'Yes' }))
    await userEvent.click(screen.getByRole('checkbox', { name: 'Swim' }))
    await userEvent.click(screen.getByRole('checkbox', { name: 'Run' }))
    await userEvent.click(screen.getByRole('radio', { name: '4 of 5' }))
    await userEvent.type(
      screen.getByRole('textbox', { name: 'Ideas?' }),
      'Sack race'
    )
    await userEvent.click(
      screen.getByRole('button', { name: 'Send my answers' })
    )
    await waitFor(() =>
      expect(calls.find((c) => c.path === '/surveys/v2/answer')?.body).toEqual({
        answers: { 1: 0, 2: [0, 2], 3: 4, 4: 'Sack race' },
      })
    )
    expect(await screen.findByText('Answered — thank you')).toBeVisible()
  })
})
