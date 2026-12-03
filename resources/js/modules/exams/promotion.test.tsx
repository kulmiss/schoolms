import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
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
      terms: [],
    },
    {
      id: 'y2',
      name: '2027/2028',
      is_current: false,
      archived: false,
      terms: [],
    },
  ],
  settings: {
    pass_mark: 50,
    max_failed_subjects: null,
    show_rank: true,
    parents_see_rank: false,
    must_pass: [],
  },
  sections: [],
}

const item = (
  id: string,
  name: string,
  decision: string,
  to: { id: string; label: string } | null,
  extra: Record<string, unknown> = {}
) => ({
  id,
  student: { id: `s-${id}`, name, student_no: `NO-${id}`, status: 'active' },
  from_section: { id: 'g1a', label: 'Grade 1 A' },
  average: 67.77,
  failed: 0,
  reason: null,
  suggestion: decision,
  decision,
  to_section: to,
  defaults: { promote: 'g2a', repeat: 'g1a' },
  ...extra,
})

const base = {
  from: { id: 'y1', name: '2026/2027', archived: false, current: true },
  years: [{ id: 'y2', name: '2027/2028', current: false }],
  sections: [
    { id: 'g1a', label: 'Grade 1 A', class: 'c1', capacity: null },
    { id: 'g2a', label: 'Grade 2 A', class: 'c2', capacity: 1 },
  ],
  subjects: [
    { id: 'mat', name: 'Mathematics' },
    { id: 'eng', name: 'English' },
  ],
  rules: { pass_mark: 50, max_failed: null, must_pass: [] },
  unpublished_exams: 1,
}

const draft = (over = false) => ({
  ...base,
  run: {
    id: 'run1',
    status: 'draft',
    to: { id: 'y2', name: '2027/2028', current: false, archived: false },
    done_at: null,
    items: [
      item('i1', 'Amina Otieno', 'promote', { id: 'g2a', label: 'Grade 2 A' }),
      item(
        'i2',
        'Brian Otieno',
        'repeat',
        { id: 'g1a', label: 'Grade 1 A' },
        {
          average: 45,
          failed: 2,
          reason: 'Average 45% is below the pass mark (50%).',
        }
      ),
    ],
    fill: [
      { section: 'g1a', label: 'Grade 1 A', planned: 1, capacity: null },
      {
        section: 'g2a',
        label: 'Grade 2 A',
        planned: over ? 2 : 1,
        capacity: 1,
      },
    ],
  },
})

type Call = { path: string; method: string; body: unknown }

function server(
  state: 'none' | 'draft' | 'full' | 'done',
  permissions?: string[]
) {
  const who = me()
  const person = {
    ...who,
    modules: ['exams'],
    access: {
      ...who.access,
      is_owner: false,
      permissions: permissions ?? [
        'exams.view',
        'exams.manage',
        'exams.promote',
        'academic.manage',
      ],
    },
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
    if (path === '/exams/settings')
      return { status: 200, body: setupBody.settings }
    if (path === '/exams/promotion' && method === 'POST')
      return { status: 201, body: draft() }
    if (path === '/exams/promotion/run1' && method === 'PATCH')
      return { status: 200, body: draft() }
    if (path.startsWith('/exams/promotion'))
      return {
        status: 200,
        body:
          state === 'none'
            ? { ...base, run: null }
            : state === 'done'
              ? {
                  ...draft(),
                  run: {
                    ...draft().run,
                    status: 'done',
                    done_at: '2027-07-31T10:00:00Z',
                  },
                }
              : draft(state === 'full'),
      }
    return { status: 200, body: { data: [], weights: [] } }
  })
  return calls
}

async function open() {
  renderApp('/exams')
  await userEvent.click(await screen.findByRole('tab', { name: 'Move up' }))
}

beforeEach(async () => {
  vi.setSystemTime(new Date('2027-07-20T09:00:00Z'))
  await clearStored()
})

describe('promotion', () => {
  it('shows progress while a big list is made, then the list', async () => {
    const preparing = (done: number) => ({
      ...draft(),
      run: {
        ...draft().run,
        status: 'preparing',
        items: [],
        fill: [],
        progress: { done, total: 5 },
      },
    })
    const answers = [preparing(3), draft()]
    const who = me()
    const calls: string[] = []
    mockApi((path, init) => {
      calls.push(`${init.method ?? 'GET'} ${path}`)
      if (path === '/auth/session')
        return {
          status: 200,
          body: {
            me: {
              ...who,
              modules: ['exams'],
              access: {
                ...who.access,
                is_owner: false,
                permissions: ['exams.view', 'exams.promote'],
              },
            },
          },
        }
      if (path === '/exams/setup') return { status: 200, body: setupBody }
      if (path === '/exams/promotion/run1/prepare')
        return { status: 200, body: answers.shift() }
      if (path.startsWith('/exams/promotion'))
        return { status: 200, body: preparing(0) }
      return { status: 200, body: { data: [], weights: [] } }
    })
    renderApp('/exams')
    await userEvent.click(await screen.findByRole('tab', { name: 'Move up' }))
    expect(await screen.findByText('Amina Otieno')).toBeInTheDocument()
    // Two rounds were asked for: 0 → 3 → all 5.
    expect(
      calls.filter((c) => c === 'POST /exams/promotion/run1/prepare')
    ).toHaveLength(2)
  })

  it('sets must-pass subjects and prepares the list', async () => {
    const calls = server('none')
    await open()
    expect(
      await screen.findByText(/1 exam of this year is not published yet/)
    ).toBeInTheDocument()

    await userEvent.click(screen.getByRole('checkbox', { name: 'Mathematics' }))
    await waitFor(() =>
      expect(calls.find((c) => c.path === '/exams/settings')?.body).toEqual({
        must_pass: ['mat'],
      })
    )

    await userEvent.click(
      screen.getByRole('button', { name: 'Prepare the list' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/exams/promotion' && c.method === 'POST')
          ?.body
      ).toEqual({
        from: 'y1',
        to: 'y2',
      })
    )
    expect(await screen.findByText('Amina Otieno')).toBeInTheDocument()
  })

  it('changes decisions one by one or for picked students, using their default section', async () => {
    const calls = server('draft')
    await open()
    expect(
      await screen.findByText('Average 45% is below the pass mark (50%).')
    ).toBeInTheDocument()

    await userEvent.click(
      screen.getByRole('combobox', { name: 'Decision for Brian Otieno' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Move up' })
    )
    await waitFor(() =>
      expect(calls.filter((c) => c.method === 'PATCH').at(-1)?.body).toEqual({
        items: ['i2'],
        decision: 'promote',
        section: 'g2a',
      })
    )

    await userEvent.click(
      screen.getByRole('checkbox', { name: 'Pick everyone in this list' })
    )
    const bar = screen.getByRole('group', { name: '2 picked:' })
    await userEvent.click(
      within(bar).getByRole('button', { name: 'Finish school' })
    )
    await waitFor(() =>
      expect(calls.filter((c) => c.method === 'PATCH').at(-1)?.body).toEqual({
        items: ['i1', 'i2'],
        decision: 'finish',
        section: null,
      })
    )
  })

  it('blocks saving while a section is too full', async () => {
    server('full')
    await open()
    expect(
      await screen.findByText(/Some sections have too many students/)
    ).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Save and move everyone' })
    ).toBeDisabled()
  })

  it('saves after a clear question', async () => {
    const calls = server('draft')
    await open()
    await userEvent.click(
      await screen.findByRole('button', { name: 'Save and move everyone' })
    )
    expect(
      await screen.findByText(
        /Into 2027\/2028: 1 move up, 1 repeat, 0 finish school/
      )
    ).toBeInTheDocument()
    const dialog = screen.getByRole('alertdialog')
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Save and move everyone' })
    )
    await waitFor(() =>
      expect(calls.some((c) => c.path === '/exams/promotion/run1/apply')).toBe(
        true
      )
    )
  })

  it('offers to make the new year current once done', async () => {
    const calls = server('done')
    await open()
    await userEvent.click(
      await screen.findByRole('button', {
        name: 'Make 2027/2028 the current year',
      })
    )
    await waitFor(() =>
      expect(
        calls.some(
          (c) => c.path === '/academic/years/y2/current' && c.method === 'POST'
        )
      ).toBe(true)
    )
  })

  it('is hidden without the right', async () => {
    server('none', ['exams.view', 'exams.manage'])
    renderApp('/exams')
    await screen.findByRole('tab', { name: 'Exams' })
    expect(
      screen.queryByRole('tab', { name: 'Move up' })
    ).not.toBeInTheDocument()
  })
})
