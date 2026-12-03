import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const scales = [
  {
    id: 'sc1',
    name: 'Standard (A–E)',
    kind: 'marks',
    built_in: true,
    bands: [
      {
        label: 'A',
        remark: 'Excellent',
        min_percent: 80,
        points: 4,
        is_pass: true,
      },
      {
        label: 'E',
        remark: 'Needs to improve',
        min_percent: 0,
        points: 0,
        is_pass: false,
      },
    ],
  },
  {
    id: 'sc2',
    name: 'Words (KG)',
    kind: 'words',
    built_in: true,
    bands: [
      {
        label: 'Excellent',
        remark: null,
        min_percent: null,
        points: null,
        is_pass: true,
      },
      {
        label: 'Needs support',
        remark: null,
        min_percent: null,
        points: null,
        is_pass: false,
      },
    ],
  },
]

const setupBody = {
  scales,
  classes: [
    { id: 'c1', name: 'Grade 1', level: 'primary', scale: 'sc1' },
    { id: 'c2', name: 'Grade 2', level: 'primary', scale: 'sc1' },
    { id: 'ck', name: 'KG 1', level: 'kg', scale: 'sc2' },
  ],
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
          weight: 33.33,
        },
        {
          id: 't2',
          name: 'Term 2',
          starts_on: '2027-01-05',
          ends_on: '2027-04-02',
          weight: 33.33,
        },
        {
          id: 't3',
          name: 'Term 3',
          starts_on: '2027-04-20',
          ends_on: '2027-07-31',
          weight: 33.34,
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
}

const exam = {
  id: 'e1',
  name: 'CAT 1',
  type: { id: 'ty1', name: 'CAT', code: 'CAT' },
  term: { id: 't1', name: 'Term 1' },
  weight: 15,
  starts_on: '2026-10-05',
  ends_on: '2026-10-09',
  status: 'draft',
  classes: [
    { id: 'c1', name: 'Grade 1' },
    { id: 'c2', name: 'Grade 2' },
  ],
  subjects_count: 5,
}

type Call = { path: string; method: string; body: unknown }

function server(permissions: string[] | null = null, modules = ['exams']) {
  const base = me()
  const person = {
    ...base,
    modules,
    access:
      permissions === null
        ? base.access
        : { ...base.access, is_owner: false, permissions },
  }
  const calls: Call[] = []
  mockApi((path, init) => {
    const method = init.method ?? 'GET'
    const body = init.body ? (JSON.parse(String(init.body)) as unknown) : null
    calls.push({ path, method, body })
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/exams/setup') return { status: 200, body: setupBody }
    if (path === '/exams?term=t1')
      return {
        status: 200,
        body: {
          data: [exam],
          weights: [
            { class: { id: 'c1', name: 'Grade 1' }, weight: 100, exams: 3 },
            { class: { id: 'c2', name: 'Grade 2' }, weight: 85, exams: 2 },
          ],
        },
      }
    if (path === '/exams' && method === 'POST')
      return { status: 201, body: { ...exam, id: 'e2', groups: [] } }
    if (path === '/exams/scales' && method === 'POST')
      return {
        status: 422,
        body: {
          message: 'One grade must start at 0%, so every mark gets a grade.',
          errors: {
            bands: ['One grade must start at 0%, so every mark gets a grade.'],
          },
        },
      }
    if (path === '/exams/settings')
      return { status: 200, body: setupBody.settings }
    return { status: 200, body: { data: [] } }
  })
  return calls
}

beforeEach(() => {
  // "Today" falls in Term 1, so it is chosen first.
  vi.setSystemTime(new Date('2026-10-01T09:00:00Z'))
})

describe('exams page', () => {
  it('shows the term’s exams and which classes do not add up to 100%', async () => {
    server()
    renderApp('/exams')
    expect(
      await screen.findByRole('heading', { name: 'CAT 1' })
    ).toBeInTheDocument()
    expect(screen.getByText(/^15% of the term result/)).toHaveTextContent(
      '15% of the term result · 25/01/2019 E.C. – 29/01/2019 E.C.'
    )
    expect(
      screen.getByText('Grade 1, Grade 2 · 5 subjects')
    ).toBeInTheDocument()
    expect(screen.getByText('Grade 1: 100%')).toBeInTheDocument()
    expect(screen.getByText('Grade 2: 85%')).toHaveAttribute(
      'title',
      '85%: the exams of this class do not add up to 100% yet.'
    )
  })

  it('lets the office add an exam with its weight and classes', async () => {
    const calls = server()
    renderApp('/exams')
    await userEvent.click(
      await screen.findByRole('button', { name: 'Add exam' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(within(dialog).getByLabelText('Name'), 'CAT 2')
    await userEvent.type(
      within(dialog).getByLabelText('Weight in the term (%)'),
      '15.5'
    )
    await userEvent.click(
      within(dialog).getByRole('checkbox', { name: 'Grade 1' })
    )
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))

    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/exams' && c.method === 'POST')?.body
      ).toEqual({
        term: 't1',
        type: 'ty1',
        name: 'CAT 2',
        weight: 15.5,
        classes: ['c1'],
        starts_on: null,
        ends_on: null,
      })
    )
  })

  it('shows teachers the exams without ways to change them', async () => {
    server(['exams.view'])
    renderApp('/exams')
    expect(
      await screen.findByRole('heading', { name: 'CAT 1' })
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Add exam' })
    ).not.toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Change CAT 1' })
    ).not.toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Delete CAT 1' })
    ).not.toBeInTheDocument()
  })

  it('shows the grading scales and the school’s errors when a scale is wrong', async () => {
    server()
    renderApp('/exams')
    await userEvent.click(await screen.findByRole('tab', { name: 'Grading' }))
    expect(
      await screen.findByRole('heading', { name: /Standard \(A–E\)/ })
    ).toBeInTheDocument()
    expect(
      screen.getByRole('heading', { name: /Words \(KG\)/ })
    ).toHaveTextContent('Words only')
    expect(screen.getByText('80%')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Add scale' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(within(dialog).getByLabelText('Name'), 'Secondary')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    expect(
      await within(dialog).findByText(
        'One grade must start at 0%, so every mark gets a grade.'
      )
    ).toBeInTheDocument()
  })

  it('checks that term weights add up to 100% and saves the pass rules', async () => {
    const calls = server()
    renderApp('/exams')
    await userEvent.click(await screen.findByRole('tab', { name: 'Setup' }))
    expect(
      await screen.findByText('Total: 100% (must be 100%)')
    ).toBeInTheDocument()

    const term3 = screen.getByLabelText('Term 3 (%)')
    await userEvent.clear(term3)
    await userEvent.type(term3, '30')
    expect(screen.getByText('Total: 96.66% (must be 100%)')).toBeInTheDocument()
    const card = screen
      .getByRole('heading', { name: 'Terms in the year result' })
      .closest('[data-slot="card"]') as HTMLElement
    expect(within(card).getByRole('button', { name: 'Save' })).toBeDisabled()

    await userEvent.type(
      screen.getByLabelText('Most failed subjects allowed to move up'),
      '2'
    )
    const rules = screen
      .getByRole('heading', { name: 'Pass rules' })
      .closest('[data-slot="card"]') as HTMLElement
    await userEvent.click(within(rules).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(calls.find((c) => c.path === '/exams/settings')?.body).toEqual({
        pass_mark: 50,
        max_failed_subjects: 2,
        show_rank: true,
        parents_see_rank: false,
      })
    )
  })

  it('does not exist when the module is off', async () => {
    server(null, [])
    renderApp('/exams')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })
})
