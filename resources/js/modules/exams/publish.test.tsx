import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { clearStored } from '@/lib/offline-store'
import type { Results } from './api'
import { resultsCsv } from './csv'

describe('results download', () => {
  it('makes a CSV that Excel opens safely', () => {
    const data: Results = {
      section: { id: 'sa', label: 'Grade 1 A' },
      words: false,
      scale: { id: 's', name: 'Standard', kind: 'marks' },
      exams: [],
      subjects: [{ id: 'm', name: 'Mathematics', code: 'MAT' }],
      rows: [
        {
          student: { id: 'x', name: '=HYPERLINK("bad")', number: null },
          cells: { m: { percent: 83.3, grade: 'A', pass: true, word: null } },
          average: 83.3,
          grade: 'A',
          pass: true,
          failed: 0,
          rank: 1,
        },
      ],
      ranked: 1,
    }
    const csv = resultsCsv(data, {
      student: 'Student',
      average: 'Average %',
      grade: 'Grade',
      position: 'Position',
    })
    expect(csv.startsWith('﻿')).toBe(true)
    expect(csv.slice(1).split('\r\n')).toEqual([
      '"Student","MAT","Average %","Grade","Position"',
      '"\'=HYPERLINK(""bad"")","83.3","83.3","A","1"',
    ])
  })
})

const setupBody = {
  scales: [],
  classes: [{ id: 'c1', name: 'Grade 1', level: 'primary', scale: 'sc1' }],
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

const exam = (status: string) => ({
  id: 'e1',
  name: 'CAT 1',
  type: { id: 'ty1', name: 'CAT', code: 'CAT' },
  term: { id: 't1', name: 'Term 1' },
  weight: 30,
  starts_on: null,
  ends_on: null,
  status,
  published_at: null,
  classes: [{ id: 'c1', name: 'Grade 1' }],
  subjects_count: 2,
})

const change = {
  id: 'r1',
  exam: 'CAT 1',
  subject: 'Mathematics',
  section: 'Grade 1 A',
  student: 'Brian Otieno',
  old: 'Absent',
  new: '40.00',
  max_marks: 50,
  reason: 'He sat the exam late',
  status: 'pending',
  is_big: true,
  requested_by: 'Mr Teacher',
  asked_at: '2026-10-20T07:00:00Z',
  decided_by: null,
  decided_at: null,
  note: null,
}

type Call = { path: string; method: string; body: unknown }

function server(permissions: string[], status = 'closed') {
  const base = me()
  const person = {
    ...base,
    modules: ['exams'],
    access: { ...base.access, is_owner: false, permissions },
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
    if (path === '/exams/setup') return { status: 200, body: setupBody }
    if (path === '/exams?term=t1')
      return { status: 200, body: { data: [exam(status)], weights: [] } }
    if (path === '/exams/e1/missing')
      return {
        status: 200,
        body: {
          data: [
            {
              subject: 'English',
              section: 'Grade 1 A',
              entered: 2,
              students: 3,
            },
          ],
        },
      }
    if (path === '/exams/e1/publish')
      return { status: 200, body: { ...exam('published'), groups: [] } }
    if (path.startsWith('/exams/change-requests/r1/'))
      return { status: 200, body: { ...change, status: 'approved' } }
    if (path.startsWith('/exams/change-requests'))
      return { status: 200, body: { data: [change] } }
    return { status: 200, body: { data: [] } }
  })
  return calls
}

beforeEach(async () => {
  vi.setSystemTime(new Date('2026-10-01T09:00:00Z'))
  await clearStored()
})

describe('publishing and mark changes', () => {
  it('shows what is missing before the principal publishes', async () => {
    const calls = server([
      'exams.view',
      'exams.manage',
      'exams.enter',
      'exams.publish',
    ])
    renderApp('/exams')
    await userEvent.click(
      await screen.findByRole('button', { name: 'Publish results' })
    )
    const dialog = await screen.findByRole('dialog')
    expect(
      await within(dialog).findByText('1 mark sheet is not complete:')
    ).toBeInTheDocument()
    expect(
      within(dialog).getByText('English · Grade 1 A: 2 of 3 entered')
    ).toBeInTheDocument()
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Publish' })
    )
    await waitFor(() =>
      expect(
        calls.some((c) => c.path === '/exams/e1/publish' && c.method === 'POST')
      ).toBe(true)
    )
  })

  it('offers no publishing to the office without the right', async () => {
    server(['exams.view', 'exams.manage', 'exams.enter'])
    renderApp('/exams')
    expect(
      await screen.findByRole('button', { name: 'Open again' })
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Publish results' })
    ).not.toBeInTheDocument()
  })

  it('lets the principal approve a change with a note', async () => {
    const calls = server(['exams.view', 'exams.enter', 'exams.publish'])
    renderApp('/exams')
    await userEvent.click(
      await screen.findByRole('tab', { name: 'Mark changes' })
    )
    expect(await screen.findByText('Brian Otieno')).toBeInTheDocument()
    expect(screen.getByText('Big change')).toBeInTheDocument()
    expect(screen.getByText('Absent → 40.00 (out of 50)')).toBeInTheDocument()
    await userEvent.type(
      screen.getByLabelText('Note (optional)'),
      'Checked the paper'
    )
    await userEvent.click(screen.getByRole('button', { name: 'Approve' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/exams/change-requests/r1/approve')?.body
      ).toEqual({ note: 'Checked the paper' })
    )
  })

  it('shows teachers their requests without approve buttons', async () => {
    server(['exams.view', 'exams.enter'], 'published')
    renderApp('/exams')
    await userEvent.click(
      await screen.findByRole('tab', { name: 'Mark changes' })
    )
    expect(await screen.findByText('Brian Otieno')).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Approve' })
    ).not.toBeInTheDocument()
  })
})
