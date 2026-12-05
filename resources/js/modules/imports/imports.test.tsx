import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

const types = {
  data: [
    {
      key: 'students',
      label: 'Students (with parents)',
      max_rows: 2000,
      columns: [
        {
          key: 'first_name',
          label: 'First name',
          required: true,
          example: 'Amina',
          help: null,
        },
        {
          key: 'last_name',
          label: 'Last name',
          required: true,
          example: 'Yusuf',
          help: null,
        },
      ],
    },
  ],
}

const preview = {
  id: 'b1',
  type: 'students',
  file_name: 'students.csv',
  ignored_columns: ['notes'],
  columns: [
    { key: 'first_name', label: 'First name' },
    { key: 'last_name', label: 'Last name' },
  ],
  rows: [
    {
      line: 2,
      values: { first_name: 'Amina', last_name: 'Yusuf' },
      errors: {},
      duplicate: null,
      notes: [],
    },
    {
      line: 3,
      values: { first_name: 'Liya', last_name: null },
      errors: { last_name: 'Required.' },
      duplicate: null,
      notes: [],
    },
    {
      line: 4,
      values: { first_name: 'Omar', last_name: 'Yusuf' },
      errors: {},
      duplicate: 'Already in the school: Omar Yusuf (HS-1).',
      notes: [],
    },
  ],
  totals: { rows: 3, ready: 1, errors: 1, duplicates: 1 },
  problem: null,
}

type Call = { path: string; method: string; body: unknown }

function person(permissions: string[]) {
  const base = me()
  return {
    ...base,
    modules: ['students', 'imports'],
    access: { ...base.access, is_owner: false, permissions },
  }
}

function api(p: unknown) {
  const calls: Call[] = []
  mockApi((path, init) => {
    const body =
      init.body instanceof FormData
        ? Object.fromEntries(init.body.entries())
        : init.body
          ? (JSON.parse(String(init.body)) as unknown)
          : null
    calls.push({ path, method: init.method ?? 'GET', body })
    if (path === '/auth/session') return { status: 200, body: { me: p } }
    if (path === '/imports') return { status: 200, body: types }
    if (path === '/imports/students' && init.method === 'POST')
      return { status: 201, body: preview }
    if (path === '/import-batches/b1/run')
      return {
        status: 200,
        body: {
          imported: 2,
          skipped_errors: 1,
          skipped_duplicates: 0,
          results: [],
        },
      }
    return { status: 200, body: { data: [] } }
  })
  return calls
}

describe('import', () => {
  it('does not exist without the right', async () => {
    api(person(['students.manage']))
    renderApp('/import')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })

  it('checks a file, shows the problems, and imports duplicates only on request', async () => {
    const user = userEvent.setup()
    const calls = api(person(['imports.use', 'students.manage']))
    renderApp('/import')

    await user.click(await screen.findByRole('button', { name: 'Check file' }))
    expect(screen.getByText('Choose a file.')).toBeInTheDocument()

    await user.upload(
      screen.getByLabelText('2. Choose your filled file'),
      new File(['first_name'], 'students.csv', { type: 'text/csv' })
    )
    await user.click(screen.getByRole('button', { name: 'Check file' }))

    expect(await screen.findByText('students.csv')).toBeInTheDocument()
    expect(screen.getByText('Last name: Required.')).toBeInTheDocument()
    expect(
      screen.getByText('These columns are not used: notes')
    ).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Import 1 row' })
    ).toBeInTheDocument()

    await user.click(
      screen.getByLabelText('Also add the 1 row that may already be here')
    )
    await user.click(screen.getByRole('button', { name: 'Import 2 rows' }))

    expect(await screen.findByText('2 rows imported')).toBeInTheDocument()
    await waitFor(() =>
      expect(calls.some((c) => c.path === '/import-batches/b1/run')).toBe(true)
    )
    expect(
      calls.find((c) => c.path === '/import-batches/b1/run')?.body
    ).toEqual({ include_duplicates: true })
  })
})
