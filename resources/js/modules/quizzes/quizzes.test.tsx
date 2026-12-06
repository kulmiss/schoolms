import i18n from '@/i18n'
import { me, mockApi, renderApp } from '@/test/render'
import { act, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { answerText, clock, localStamp, nextDay, subjectsOf } from './helpers'

type Call = { path: string; method: string; body: unknown }

const options = [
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

const bank = [
  {
    id: 'q1',
    kind: 'choice',
    text: '2 + 2?',
    points: 1,
    choices: ['3', '4'],
    answer: 1,
    can_edit: true,
  },
  {
    id: 'q2',
    kind: 'number',
    text: 'Half of 7?',
    points: 2,
    choices: null,
    answer: { value: 3.5, range: 0 },
    can_edit: false,
  },
]

const attempt = (over: Record<string, unknown> = {}) => ({
  id: 't1',
  quiz: {
    title: 'Numbers check',
    subject: 'Mathematics',
    instructions: null,
    closes_at: '2026-10-21T15:00:00Z',
  },
  own: true,
  number: 1,
  due_at: '2026-10-20T09:20:00Z',
  now: '2026-10-20T09:00:00Z',
  finished: false,
  score: null,
  total: 3,
  tab_leaves: 0,
  answers_shown: false,
  questions: [
    {
      id: 11,
      kind: 'choice',
      text: '2 + 2?',
      points: 1,
      choices: [
        { value: 1, text: '4' },
        { value: 0, text: '3' },
      ],
      given: null,
      right: null,
      answer: null,
    },
    {
      id: 12,
      kind: 'number',
      text: 'Half of 7?',
      points: 2,
      choices: [],
      given: null,
      right: null,
      answer: null,
    },
  ],
  ...over,
})

function server(permissions: string[]) {
  const who = me()
  const person = {
    ...who,
    modules: ['quizzes', 'portal', 'notifications'],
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
    if (path === '/quizzes/options')
      return { status: 200, body: { sections: options } }
    if (path === '/quizzes?page=1')
      return {
        status: 200,
        body: {
          more: false,
          data: [
            {
              id: 'z1',
              title: 'Numbers check',
              subject: 'Mathematics',
              sections: ['Grade 7 A'],
              opens_at: '2026-10-20T07:00:00Z',
              closes_at: '2026-10-21T15:00:00Z',
              minutes: 20,
              attempts: 1,
              shuffle: true,
              state: 'open',
              questions: 2,
              by: 'Tom Teacher',
              can_manage: true,
            },
          ],
        },
      }
    if (path === '/quizzes/z1/results')
      return {
        status: 200,
        body: {
          total: 3,
          data: [
            {
              student: 's1',
              name: 'Amina Otieno',
              tries: 1,
              best: 3,
              running: false,
              tab_leaves: 2,
              last: null,
            },
          ],
        },
      }
    if (path.startsWith('/quizzes/bank?subject='))
      return { status: 200, body: { data: bank } }
    if (path === '/quizzes/bank' && method === 'POST')
      return { status: 201, body: { ...bank[0], id: 'q9' } }
    if (path === '/quizzes' && method === 'POST')
      return { status: 201, body: { id: 'z2' } }
    if (path === '/quizzes/portal/amina')
      return {
        status: 200,
        body: {
          self: true,
          data: [
            {
              id: 'z1',
              title: 'Numbers check',
              subject: 'Mathematics',
              instructions: null,
              opens_at: '2026-10-20T07:00:00Z',
              closes_at: '2026-10-21T15:00:00Z',
              minutes: 20,
              attempts: 2,
              state: 'open',
              questions: 2,
              tries: [
                {
                  id: 't0',
                  score: 1,
                  total: 3,
                  submitted_at: '2026-10-20T08:00:00Z',
                },
              ],
              running: null,
              can_start: true,
            },
          ],
        },
      }
    if (path === '/quizzes/z1/start') return { status: 201, body: attempt() }
    if (path === '/quizzes/attempts/t1') return { status: 200, body: attempt() }
    if (path === '/quizzes/attempts/t1/submit')
      return { status: 200, body: attempt({ finished: true, score: 3 }) }
    if (path === '/quizzes/attempts/t0')
      return {
        status: 200,
        body: attempt({
          id: 't0',
          own: false,
          finished: true,
          score: 1,
          answers_shown: true,
          questions: [
            {
              ...attempt().questions[0],
              given: 1,
              right: true,
              answer: 1,
            },
            {
              ...attempt().questions[1],
              given: '4.5',
              right: false,
              answer: { value: 3.5, range: 0 },
            },
          ],
        }),
      }
    return { status: 200, body: { ok: true } }
  })
  return calls
}

beforeEach(() => {
  vi.useFakeTimers({ shouldAdvanceTime: true, toFake: ['Date'] })
  // 20 October 2026, 12:00 in Addis Ababa (the test school's zone).
  vi.setSystemTime(new Date('2026-10-20T09:00:00Z'))
})

afterEach(() => {
  vi.useRealTimers()
})

describe('quiz helpers', () => {
  it('works out times, subjects and answers in words', () => {
    expect(
      localStamp('Africa/Addis_Ababa', new Date('2026-10-31T22:30:00Z'))
    ).toEqual({
      day: '2026-11-01',
      time: '01:30',
    })
    expect(nextDay('2026-12-31')).toBe('2027-01-01')
    expect(nextDay('2028-02-28')).toBe('2028-02-29')
    expect(clock(65)).toBe('1:05')
    expect(clock(3609)).toBe('1:00:09')
    expect(clock(-4)).toBe('0:00')
    expect(subjectsOf(options).map((s) => s.name)).toEqual([
      'French',
      'Mathematics',
    ])
    const t = i18n.t.bind(i18n)
    expect(
      answerText({ kind: 'choice', choices: ['3', '4'], answer: 1 }, t)
    ).toBe('4')
    expect(
      answerText({ kind: 'truefalse', choices: null, answer: false }, t)
    ).toBe('False')
    expect(
      answerText({ kind: 'short', choices: null, answer: ['a', 'b'] }, t)
    ).toBe('a / b')
    expect(
      answerText(
        { kind: 'number', choices: null, answer: { value: 3.5, range: 0.1 } },
        t
      )
    ).toBe('3.5 (± 0.1)')
    expect(
      answerText(
        { kind: 'number', choices: null, answer: { value: 3.5, range: 0 } },
        t
      )
    ).toBe('3.5')
  })
})

describe('quizzes for staff', () => {
  it('sets a quiz for two classes with questions from the bank', async () => {
    const calls = server(['quizzes.create'])
    renderApp('/quizzes')
    const list = await screen.findByRole('list', { name: 'Quizzes' })
    expect(within(list).getByText('Numbers check')).toBeInTheDocument()

    await userEvent.click(within(list).getByRole('button', { name: 'Results' }))
    const results = await screen.findByRole('dialog')
    expect(await within(results).findByText('3 / 3')).toBeInTheDocument()
    await userEvent.keyboard('{Escape}')

    await userEvent.click(screen.getByRole('button', { name: 'New quiz' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: 'Grade 7 A' })
    )
    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: 'Grade 7 B' })
    )
    expect(
      within(dialog).getByRole('combobox', { name: 'Subject' })
    ).toHaveTextContent('Mathematics')
    await userEvent.type(within(dialog).getByLabelText('Title'), 'Numbers')
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Set the quiz' })
    )
    expect(within(dialog).getByRole('alert')).toHaveTextContent(
      'Choose at least one question.'
    )
    // Ticked out of order; sent in the bank's order.
    await userEvent.click(
      await within(dialog).findByRole('checkbox', { name: /Half of 7/ })
    )
    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: /2 \+ 2/ })
    )
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Set the quiz' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/quizzes' && c.method === 'POST')?.body
      ).toEqual({
        sections: ['a', 'b'],
        subject: 'ma',
        title: 'Numbers',
        instructions: '',
        opens_at: '2026-10-20 12:00',
        closes_at: '2026-10-21 18:00',
        minutes: 20,
        attempts: 1,
        shuffle: true,
        questions: ['q1', 'q2'],
      })
    )
  })

  it('adds a multiple-choice question to the bank', async () => {
    const calls = server(['quizzes.create'])
    renderApp('/quizzes')
    await userEvent.click(
      await screen.findByRole('tab', { name: 'Question bank' })
    )
    const bankList = await screen.findByRole('list', { name: 'Question bank' })
    expect(within(bankList).getByText(/Answer: 4/)).toBeInTheDocument()
    // Only own questions can be changed.
    expect(
      within(bankList).getAllByRole('button', { name: 'Change' })
    ).toHaveLength(1)

    await userEvent.click(
      screen.getByRole('button', { name: 'Add a question' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(within(dialog).getByLabelText('Question'), 'Biggest?')
    await userEvent.type(within(dialog).getByLabelText('Choice 1'), '9')
    await userEvent.type(within(dialog).getByLabelText('Choice 2'), '1')
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Add a choice' })
    )
    await userEvent.type(within(dialog).getByLabelText('Choice 3'), '5')
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Take out choice 2' })
    )
    await userEvent.click(
      within(dialog).getByRole('radio', { name: 'Right answer: choice 1' })
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/quizzes/bank' && c.method === 'POST')
          ?.body
      ).toEqual({
        kind: 'choice',
        text: 'Biggest?',
        points: 1,
        choices: ['9', '5'],
        correct: 0,
        subject: 'fr',
      })
    )
  })
})

describe('taking a quiz', () => {
  it('starts from the portal, saves answers, counts leaving the page and hands in', async () => {
    const calls = server(['portal.self'])
    renderApp('/portal/quizzes/amina')
    expect(await screen.findByText('Try 1: 1 / 3')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Start' }))

    expect(await screen.findByText('Time left: 20:00')).toBeInTheDocument()
    const group = screen.getByRole('radiogroup', { name: '2 + 2?' })
    await userEvent.click(within(group).getByRole('radio', { name: '4' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/quizzes/attempts/t1/answers')?.body
      ).toEqual({ answers: { 11: 1 } })
    )
    await userEvent.type(
      screen.getByRole('textbox', { name: 'Half of 7?' }),
      '3,5'
    )

    // Leaving the page shows a warning and tells the server.
    Object.defineProperty(document, 'visibilityState', {
      configurable: true,
      value: 'hidden',
    })
    act(() => {
      document.dispatchEvent(new Event('visibilitychange'))
    })
    Object.defineProperty(document, 'visibilityState', {
      configurable: true,
      value: 'visible',
    })
    expect(await screen.findByText(/You left the quiz page/)).toBeVisible()
    expect(calls.some((c) => c.path === '/quizzes/attempts/t1/left')).toBe(true)

    await userEvent.click(screen.getByRole('button', { name: 'Hand in' }))
    const confirm = await screen.findByRole('alertdialog')
    await userEvent.click(
      within(confirm).getByRole('button', { name: 'Hand in' })
    )
    expect(await screen.findByText('Score: 3 / 3')).toBeVisible()
    expect(
      screen.getByText('The right answers show after the quiz closes.')
    ).toBeVisible()
    // The typed answer was sent before handing in.
    const saves = calls.filter((c) => c.path === '/quizzes/attempts/t1/answers')
    expect(saves.at(-1)?.body).toEqual({ answers: { 12: '3,5' } })
    const order = calls.map((c) => c.path)
    expect(order.lastIndexOf('/quizzes/attempts/t1/answers')).toBeLessThan(
      order.indexOf('/quizzes/attempts/t1/submit')
    )
  })

  it('shows right and wrong answers once the quiz has closed', async () => {
    server(['portal.view'])
    renderApp('/quizzes/take/t0')
    expect(await screen.findByText('Score: 1 / 3')).toBeVisible()
    expect(screen.getByText('Your answer: 4')).toBeVisible()
    expect(screen.getByText('Your answer: 4.5')).toBeVisible()
    expect(screen.getByText('Right answer: 3.5')).toBeVisible()
    expect(
      screen.getAllByText(/^(Right|Not right)$/).map((e) => e.textContent)
    ).toEqual(['Right', 'Not right'])
    expect(screen.queryByRole('button', { name: 'Hand in' })).toBeNull()
  })
})
