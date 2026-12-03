import { me, mockApi, renderApp } from '@/test/render'
import { act, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { clearStored } from '@/lib/offline-store'
import './boot'
import { cellText, gradeFor, readCell, readWord, wordValue } from './cells'

const bands = [
  { label: 'A', min_percent: 80, is_pass: true },
  { label: 'B', min_percent: 70, is_pass: true },
  { label: 'C', min_percent: 60, is_pass: true },
  { label: 'D', min_percent: 50, is_pass: true },
  { label: 'E', min_percent: 0, is_pass: false },
]

describe('mark cells', () => {
  it('reads what the teacher types', () => {
    expect(readCell('', 50)).toEqual({ state: null, score: null })
    expect(readCell(' 45.5 ', 50)).toEqual({ state: 'scored', score: 45.5 })
    expect(readCell('12,25', 50)).toEqual({ state: 'scored', score: 12.25 })
    expect(readCell('a', 50)).toEqual({ state: 'absent', score: null })
    expect(readCell('AB', 50)).toEqual({ state: 'absent', score: null })
    expect(readCell('e', 50)).toEqual({ state: 'excused', score: null })
    expect(readCell('50', 50)).toEqual({ state: 'scored', score: 50 })
    // Wrong: over the maximum, 3 decimals, below 0, words.
    expect(readCell('50.01', 50)).toBeNull()
    expect(readCell('1.234', 50)).toBeNull()
    expect(readCell('-1', 50)).toBeNull()
    expect(readCell('ten', 50)).toBeNull()
  })

  it('shows saved marks and finds the grade', () => {
    expect(cellText(null)).toBe('')
    expect(cellText({ state: 'scored', score: 45.5, word: null })).toBe('45.5')
    expect(cellText({ state: 'absent', score: null, word: null })).toBe('AB')
    expect(cellText({ state: 'excused', score: null, word: null })).toBe('EX')
    expect(gradeFor(bands, 80)?.label).toBe('A')
    expect(gradeFor(bands, 79.99)?.label).toBe('B')
    expect(gradeFor(bands, 0)?.label).toBe('E')
  })

  it('keeps words-only grades apart from absent and excused', () => {
    expect(wordValue({ state: 'scored', score: null, word: 'AB' })).toBe(
      'word:AB'
    )
    expect(readWord('word:AB')).toEqual({
      state: 'scored',
      score: null,
      word: 'AB',
    })
    expect(readWord('state:absent')).toEqual({
      state: 'absent',
      score: null,
      word: null,
    })
    expect(readWord('')).toEqual({ state: null, score: null, word: null })
  })
})

const setupBody = {
  scales: [],
  classes: [],
  types: [{ id: 'ty1', name: 'CAT', code: 'CAT' }],
  years: [
    {
      id: 'y1',
      name: '2026/2027',
      is_current: true,
      archived: false,
      terms: [
        {
          id: 't1',
          name: 'Term 1',
          starts_on: '2026-09-01',
          ends_on: '2026-12-18',
          weight: 100,
        },
      ],
    },
  ],
  settings: {
    pass_mark: 50,
    max_failed_subjects: null,
    show_rank: true,
    parents_see_rank: false,
  },
  sections: [{ id: 'sa', label: 'Grade 1 A', class: 'c1' }],
}

const students = [
  { id: 's1', name: 'Amina Otieno', number: 'HS-1', mark: null },
  { id: 's2', name: 'Brian Otieno', number: 'HS-2', mark: null },
  { id: 's3', name: 'Chebet Otieno', number: 'HS-3', mark: null },
]

type Call = {
  path: string
  method: string
  body: Record<string, unknown> | null
}

function server(options: { locked?: string } = {}) {
  const base = me()
  const person = {
    ...base,
    modules: ['exams'],
    access: {
      ...base.access,
      is_owner: false,
      permissions: ['exams.view', 'exams.enter'],
    },
  }
  const state = { online: true, version: 0 }
  const calls: Call[] = []
  mockApi((path, init) => {
    const method = init.method ?? 'GET'
    if (!state.online) throw new TypeError('Failed to fetch')
    calls.push({
      path,
      method,
      body: init.body
        ? (JSON.parse(String(init.body)) as Record<string, unknown>)
        : null,
    })
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/exams/setup') return { status: 200, body: setupBody }
    if (path === '/exams?term=t1')
      return {
        status: 200,
        body: {
          data: [
            {
              id: 'e1',
              name: 'CAT 1',
              type: null,
              term: { id: 't1', name: 'Term 1' },
              weight: 30,
              starts_on: null,
              ends_on: null,
              status: 'open',
              classes: [],
              subjects_count: 1,
            },
          ],
          weights: [],
        },
      }
    if (path === '/exams/e1/sheets')
      return {
        status: 200,
        body: {
          exam: { id: 'e1', name: 'CAT 1', status: 'open' },
          data: [
            {
              id: 'x1',
              subject: { name: 'Mathematics', code: 'MAT' },
              section: { id: 'sa', label: 'Grade 1 A' },
              entered: 0,
              students: 3,
            },
          ],
        },
      }
    if (path === '/exams/marks' && method === 'PUT') state.version += 1
    if (path.startsWith('/exams/marks'))
      return {
        status: 200,
        body: {
          exam: { id: 'e1', name: 'CAT 1', status: 'open' },
          sheet: 'x1',
          subject: { name: 'Mathematics', code: 'MAT' },
          section: { id: 'sa', label: 'Grade 1 A' },
          max_marks: 50,
          scale: { kind: 'marks', bands },
          version: state.version,
          changed_at: null,
          locked: options.locked ?? null,
          locked_message: options.locked
            ? 'Results are locked. Ask the principal.'
            : null,
          students,
        },
      }
    if (path === '/exams/change-requests' && method === 'POST')
      return { status: 201, body: {} }
    if (path.startsWith('/exams/results'))
      return {
        status: 200,
        body: {
          section: { id: 'sa', label: 'Grade 1 A' },
          words: false,
          scale: { id: 'sc1', name: 'Standard', kind: 'marks' },
          exams: [
            { id: 'e1', name: 'CAT 1', weight: 30 },
            { id: 'e2', name: 'End of term', weight: 70 },
          ],
          subjects: [{ id: 'm', name: 'Mathematics', code: 'MAT' }],
          rows: [
            {
              student: { id: 's1', name: 'Amina Otieno', number: null },
              cells: {
                m: { percent: 83.3, grade: 'A', pass: true, word: null },
              },
              average: 83.3,
              grade: 'A',
              pass: true,
              failed: 0,
              rank: 1,
            },
            {
              student: { id: 's2', name: 'Brian Otieno', number: null },
              cells: {
                m: { percent: 42, grade: 'E', pass: false, word: null },
              },
              average: 42,
              grade: 'E',
              pass: false,
              failed: 1,
              rank: 2,
            },
          ],
          ranked: 2,
        },
      }
    return { status: 200, body: { data: [] } }
  })
  return { state, calls }
}

async function openSheet() {
  renderApp('/exams')
  await userEvent.click(
    await screen.findByRole('button', { name: /Mathematics/ })
  )
  return screen.findByRole('heading', { name: 'Mathematics · Grade 1 A' })
}

beforeEach(async () => {
  vi.setSystemTime(new Date('2026-10-01T09:00:00Z'))
  await clearStored()
})

describe('entering marks', () => {
  it('works like a spreadsheet column and saves the whole sheet', async () => {
    const { calls } = server()
    await openSheet()
    expect(
      screen.getByText(/CAT 1 · out of 50 · 0 of 3 entered/)
    ).toBeInTheDocument()

    const amina = screen.getByLabelText('Mark for Amina Otieno')
    await userEvent.type(amina, '45.5{Enter}')
    // Enter goes to the next student.
    expect(screen.getByLabelText('Mark for Brian Otieno')).toHaveFocus()
    await userEvent.keyboard('a')
    expect(screen.getByText('91%')).toBeInTheDocument()
    expect(
      screen.getByText(/2 of 3 entered · class average 91%/)
    ).toBeInTheDocument()

    // A wrong mark: shown, and saving waits until it is fixed.
    await userEvent.type(screen.getByLabelText('Mark for Chebet Otieno'), '51')
    expect(screen.getByRole('alert')).toHaveTextContent('1 mark is not right')
    expect(screen.getByRole('button', { name: 'Save marks' })).toBeDisabled()
    await userEvent.clear(screen.getByLabelText('Mark for Chebet Otieno'))
    await userEvent.type(screen.getByLabelText('Mark for Chebet Otieno'), 'e')

    await userEvent.click(screen.getByRole('button', { name: 'Save marks' }))
    await waitFor(() =>
      expect(calls.some((c) => c.method === 'PUT')).toBe(true)
    )
    const put = calls.find((c) => c.method === 'PUT')
    expect(put?.body).toMatchObject({
      sheet: 'x1',
      section: 'sa',
      base_version: 0,
      marks: [
        { student: 's1', state: 'scored', score: 45.5, word: null },
        { student: 's2', state: 'absent', score: null, word: null },
        { student: 's3', state: 'excused', score: null, word: null },
      ],
    })
    expect(String(put?.body?.client_id)).toMatch(/^[0-9a-f-]{36}$/)
  })

  it('fills a pasted column from Excel downwards', async () => {
    server()
    await openSheet()
    const amina = screen.getByLabelText('Mark for Amina Otieno')
    amina.focus()
    await userEvent.paste('40\t\n35\n20\n')
    expect(amina).toHaveValue('40')
    expect(screen.getByLabelText('Mark for Brian Otieno')).toHaveValue('35')
    expect(screen.getByLabelText('Mark for Chebet Otieno')).toHaveValue('20')
  })

  it('keeps the marks on the phone without internet and sends them later', async () => {
    const { state, calls } = server()
    await openSheet()
    await userEvent.type(screen.getByLabelText('Mark for Amina Otieno'), '30')
    state.online = false
    await userEvent.click(screen.getByRole('button', { name: 'Save marks' }))
    expect(
      await screen.findByText(
        'No internet. Saved on this phone; it will be sent when you are online.'
      )
    ).toBeInTheDocument()
    expect(
      await screen.findByText(/^Saved on this phone at /)
    ).toBeInTheDocument()
    expect(calls.filter((c) => c.method === 'PUT')).toHaveLength(0)

    state.online = true
    await act(async () => {
      window.dispatchEvent(new Event('online'))
    })
    await waitFor(() =>
      expect(calls.filter((c) => c.method === 'PUT')).toHaveLength(1)
    )
    expect(calls.find((c) => c.method === 'PUT')?.body).toMatchObject({
      base_version: 0,
      marks: [
        { student: 's1', state: 'scored', score: 30, word: null },
        { student: 's2', state: null, score: null, word: null },
        { student: 's3', state: null, score: null, word: null },
      ],
    })
  })

  it('asks the principal to change a published mark', async () => {
    const { calls } = server({ locked: 'published' })
    await openSheet()
    await userEvent.click(
      screen.getAllByRole('button', { name: 'Ask to change' })[1]!
    )
    const dialog = await screen.findByRole('dialog')
    expect(
      within(dialog).getByRole('heading', {
        name: 'Change the mark of Brian Otieno',
      })
    ).toBeInTheDocument()
    const send = within(dialog).getByRole('button', {
      name: 'Send to the principal',
    })
    await userEvent.type(within(dialog).getByLabelText('New mark'), '51')
    await userEvent.type(
      within(dialog).getByLabelText('Reason'),
      'He sat the exam late'
    )
    // Over the maximum (50): not sent.
    expect(send).toBeDisabled()
    await userEvent.clear(within(dialog).getByLabelText('New mark'))
    await userEvent.type(within(dialog).getByLabelText('New mark'), '40')
    await userEvent.click(send)
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/exams/change-requests')?.body
      ).toEqual({
        sheet: 'x1',
        section: 'sa',
        student: 's2',
        reason: 'He sat the exam late',
        state: 'scored',
        score: 40,
        word: null,
      })
    )
  })

  it('shows why a sheet cannot be changed', async () => {
    server({ locked: 'published' })
    await openSheet()
    expect(
      screen.getByText('Results are locked. Ask the principal.')
    ).toBeInTheDocument()
    expect(screen.getByLabelText('Mark for Amina Otieno')).toBeDisabled()
    expect(
      screen.queryByRole('button', { name: 'Save marks' })
    ).not.toBeInTheDocument()
  })

  it('shows a section’s results with grades and positions', async () => {
    server()
    renderApp('/exams')
    await userEvent.click(await screen.findByRole('tab', { name: 'Results' }))
    const table = await screen.findByRole('table', {
      name: 'Results of Grade 1 A',
    })
    expect(
      screen.getByText(
        'Term result = CAT 1 30% + End of term 70%. Absent = 0; excused or not entered = left out.'
      )
    ).toBeInTheDocument()
    const brian = within(table).getByRole('row', { name: /Brian Otieno/ })
    expect(within(brian).getByText('42 E')).toHaveClass('text-destructive')
    expect(within(brian).getByText('2 of 2')).toBeInTheDocument()
  })
})
