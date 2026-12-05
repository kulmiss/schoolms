import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { clearStored } from '@/lib/offline-store'

const setupBody = {
  scales: [],
  classes: [],
  types: [],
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
    report_template: 'classic',
    paper: 'A4',
  },
  sections: [{ id: 'sa', label: 'Grade 1 A', class: 'c1' }],
}

const list = (
  may: { comment: boolean; decide: boolean },
  status = 'draft'
) => ({
  section: { id: 'sa', label: 'Grade 1 A' },
  period: 'Term 1 · 2026/2027',
  archived: false,
  may,
  counts: {
    draft: status === 'draft' ? 2 : 0,
    approved: status === 'approved' ? 2 : 0,
    published: 0,
  },
  cards: [
    {
      id: 'r1',
      student: { id: 's1', name: 'Amina Otieno', number: null },
      status,
      teacher_comment: 'Good work.',
      principal_comment: null,
      average: 67.77,
      grade: 'C',
      rank: 2,
      held: false,
    },
    {
      id: 'r2',
      student: { id: 's2', name: 'Brian Otieno', number: null },
      status,
      teacher_comment: null,
      principal_comment: null,
      average: 66,
      grade: 'C',
      rank: 3,
      held: true,
    },
  ],
})

type Call = { path: string; method: string; body: unknown }

function server(
  permissions: string[],
  may: { comment: boolean; decide: boolean },
  status = 'draft'
) {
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
    if (path.startsWith('/exams/report-cards/approve'))
      return { status: 200, body: list(may, 'approved') }
    if (path.startsWith('/exams/report-cards'))
      return { status: 200, body: list(may, status) }
    return { status: 200, body: { data: [], weights: [] } }
  })
  return calls
}

beforeEach(async () => {
  vi.setSystemTime(new Date('2026-10-01T09:00:00Z'))
  await clearStored()
})

describe('report cards', () => {
  it('lets the principal approve, and shows cards held for fees', async () => {
    const calls = server(
      ['exams.view', 'exams.manage', 'exams.enter', 'exams.publish'],
      { comment: true, decide: true }
    )
    renderApp('/exams')
    await userEvent.click(
      await screen.findByRole('tab', { name: 'Report cards' })
    )
    expect(await screen.findByText('Amina Otieno')).toBeInTheDocument()
    expect(
      screen.getByText('2 draft · 0 approved · 0 published')
    ).toBeInTheDocument()
    expect(screen.getAllByText('Held (fees)')).toHaveLength(1)
    expect(screen.getByText('67.77% · C · 2 of 2')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Approve all' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/exams/report-cards/approve')?.body
      ).toEqual({ section: 'sa', term: 't1' })
    )
    expect(
      await screen.findByRole('button', { name: 'Publish' })
    ).toBeInTheDocument()
  })

  it('lets the class teacher change a comment but not approve', async () => {
    const calls = server(['exams.view', 'exams.enter'], {
      comment: true,
      decide: false,
    })
    renderApp('/exams')
    await userEvent.click(
      await screen.findByRole('tab', { name: 'Report cards' })
    )
    const comments = await screen.findAllByLabelText('Class teacher’s comment')
    await userEvent.clear(comments[0]!)
    await userEvent.type(comments[0]!, 'Works hard.')
    await userEvent.tab()
    await waitFor(() =>
      expect(
        calls.find(
          (c) => c.path === '/exams/report-cards/r1' && c.method === 'PATCH'
        )?.body
      ).toEqual({ teacher_comment: 'Works hard.' })
    )
    expect(
      screen.queryByRole('button', { name: 'Approve all' })
    ).not.toBeInTheDocument()
    expect(
      screen.queryByLabelText('Principal’s comment')
    ).not.toBeInTheDocument()
  })

  it('locks comments once the cards are approved', async () => {
    server(
      ['exams.view', 'exams.enter', 'exams.publish'],
      { comment: true, decide: true },
      'approved'
    )
    renderApp('/exams')
    await userEvent.click(
      await screen.findByRole('tab', { name: 'Report cards' })
    )
    const comments = await screen.findAllByLabelText('Class teacher’s comment')
    expect(comments[0]).toBeDisabled()
    expect(
      screen.getByRole('button', { name: 'Open again for changes' })
    ).toBeInTheDocument()
  })
})
