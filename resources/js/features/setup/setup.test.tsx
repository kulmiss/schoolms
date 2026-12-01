import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

type Call = { path: string; method: string; body: Record<string, unknown> }

interface State {
  levels: string[]
  years: { id: string; name: string; is_current: boolean; terms: [] }[]
  classes: { id: string }[]
  completed: boolean
  modules: string[]
  permissions: string[] | null
}

function setup(over: Partial<State> = {}) {
  const state: State = {
    levels: ['primary'],
    years: [],
    classes: [],
    completed: false,
    modules: ['academic', 'students'],
    permissions: null,
    ...over,
  }
  const base = me()
  const person = {
    ...base,
    school: {
      ...base.school,
      calendar: 'gregorian',
      date_format: 'DD/MM/YYYY',
    },
    modules: state.modules,
    access:
      state.permissions === null
        ? base.access
        : { ...base.access, is_owner: false, permissions: state.permissions },
  }
  const calls: Call[] = []
  mockApi((path, init) => {
    const method = init.method ?? 'GET'
    const body = init.body
      ? (JSON.parse(String(init.body)) as Record<string, unknown>)
      : {}
    calls.push({ path, method, body })
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/school')
      return {
        status: 200,
        body: {
          name: 'Hope School',
          setup_completed: state.completed,
          settings: { 'school.levels': state.levels },
        },
      }
    if (path === '/academic/years' && method === 'GET')
      return { status: 200, body: { data: state.years } }
    if (path === '/academic/years' && method === 'POST') {
      if (!body.name)
        return {
          status: 422,
          body: {
            message: 'Please check the form.',
            errors: { name: ['Please type a name.'] },
          },
        }
      state.years = [
        { id: 'y1', name: String(body.name), is_current: true, terms: [] },
      ]
      return { status: 201, body: { id: 'y1' } }
    }
    if (path === '/academic/classes')
      return { status: 200, body: { data: state.classes } }
    if (path === '/academic/sample' && method === 'POST') {
      state.classes = [{ id: 'c1' }]
      return { status: 201, body: { classes: 6, subjects: 8 } }
    }
    if (path === '/academic/sample' && method === 'DELETE') {
      state.classes = []
      return { status: 200, body: {} }
    }
    if (path === '/school/setup/complete') {
      state.completed = true
      return { status: 200, body: {} }
    }
    return { status: 200, body: { data: [] } }
  })
  return calls
}

async function pickDate(
  groupId: string,
  day: string,
  month: string,
  year: string
) {
  const group = within(document.getElementById(groupId) as HTMLElement)
  await userEvent.click(group.getByRole('combobox', { name: 'Day' }))
  await userEvent.click(await screen.findByRole('option', { name: day }))
  await userEvent.click(group.getByRole('combobox', { name: 'Month' }))
  await userEvent.click(await screen.findByRole('option', { name: month }))
  await userEvent.type(group.getByLabelText('Year'), year)
}

describe('setup guide', () => {
  it('shows every step in order with what is done', async () => {
    setup()
    renderApp('/setup')
    expect(
      await screen.findByRole('heading', { name: 'Set up your school' })
    ).toBeInTheDocument()
    const titles = within(screen.getByRole('list', { name: 'Setup steps' }))
      .getAllByRole('heading', { level: 2 })
      .map((h) => h.textContent)
    expect(titles).toEqual([
      '1. School details',
      '2. Levels',
      '3. Branches(optional)',
      '4. School year and terms',
      '5. Classes and subjects',
      '6. Student numbers',
    ])
    expect(screen.getAllByRole('img', { name: 'Not done yet' })).toHaveLength(2)
  })

  it('adds the year and splits it into terms', async () => {
    const calls = setup()
    renderApp('/setup')
    await screen.findByLabelText('Year name')
    await userEvent.type(screen.getByLabelText('Year name'), '2026/2027')
    await pickDate('setup-year-start', '1', 'September', '2026')
    await pickDate('setup-year-end', '31', 'July', '2027')
    await userEvent.click(screen.getByRole('button', { name: 'Add the year' }))
    expect(
      await screen.findByText('Current year: 2026/2027.')
    ).toBeInTheDocument()
    const posts = calls.filter((c) => c.method === 'POST')
    expect(posts.map((c) => [c.path, c.body])).toEqual([
      [
        '/academic/years',
        { name: '2026/2027', starts_on: '2026-09-01', ends_on: '2027-07-31' },
      ],
      [
        '/academic/years/y1/terms',
        { name: 'Term 1', starts_on: '2026-09-01', ends_on: '2027-02-14' },
      ],
      [
        '/academic/years/y1/terms',
        { name: 'Term 2', starts_on: '2027-02-15', ends_on: '2027-07-31' },
      ],
    ])
  })

  it('shows the server message under the field', async () => {
    const calls = setup()
    renderApp('/setup')
    await userEvent.click(
      await screen.findByRole('button', { name: 'Add the year' })
    )
    expect(await screen.findByText('Please type a name.')).toBeInTheDocument()
    expect(calls.some((c) => c.path.includes('/terms'))).toBe(false)
  })

  it('adds and removes the sample classes', async () => {
    const calls = setup()
    renderApp('/setup')
    await userEvent.click(
      await screen.findByRole('button', { name: 'Add sample classes' })
    )
    const remove = await screen.findByRole('button', {
      name: 'Remove sample classes',
    })
    await userEvent.click(remove)
    const dialog = await screen.findByRole('alertdialog')
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Remove sample classes' })
    )
    expect(
      await screen.findByRole('button', { name: 'Add sample classes' })
    ).toBeInTheDocument()
    expect(
      calls.filter((c) => c.path === '/academic/sample').map((c) => c.method)
    ).toEqual(['POST', 'DELETE'])
  })

  it('needs levels before sample classes and finishing', async () => {
    setup({ levels: [] })
    renderApp('/setup')
    expect(
      await screen.findByRole('button', { name: 'Add sample classes' })
    ).toBeDisabled()
    expect(screen.getByText('Choose your levels first.')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Finish setup' })).toBeDisabled()
  })

  it('finishes the setup and goes home', async () => {
    const calls = setup()
    renderApp('/setup')
    await userEvent.click(
      await screen.findByRole('button', { name: 'Finish setup' })
    )
    await waitFor(() =>
      expect(calls.some((c) => c.path === '/school/setup/complete')).toBe(true)
    )
    expect(
      await screen.findByText('Setup finished. Welcome!')
    ).toBeInTheDocument()
  })

  it('hides the year and class steps without the academic right', async () => {
    setup({ permissions: ['school.settings.manage'] })
    renderApp('/setup')
    await screen.findByRole('heading', { name: 'Set up your school' })
    const titles = within(screen.getByRole('list', { name: 'Setup steps' }))
      .getAllByRole('heading', { level: 2 })
      .map((h) => h.textContent)
    expect(titles).toEqual([
      '1. School details',
      '2. Levels',
      '3. Student numbers',
    ])
  })

  it('does not exist for people without the settings right', async () => {
    setup({ permissions: ['students.view'] })
    renderApp('/setup')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })
})
