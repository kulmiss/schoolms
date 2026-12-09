import { me, mockApi, renderApp } from '@/test/render'
import { screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'

const years = {
  data: [
    {
      id: 'y1',
      name: '2019 E.C.',
      starts_on: '2026-09-11',
      ends_on: '2027-07-07',
      is_current: true,
      archived: false,
      terms: [
        {
          id: 't1',
          name: 'Semester 1',
          starts_on: '2026-09-11',
          ends_on: '2027-01-31',
        },
      ],
    },
  ],
}

function person(permissions: string[]) {
  const base = me()
  return {
    ...base,
    modules: ['academic'],
    access: { ...base.access, is_owner: false, permissions },
  }
}

function api(p: unknown) {
  return mockApi((path) => {
    if (path === '/auth/session') return { status: 200, body: { me: p } }
    if (path === '/academic/years') return { status: 200, body: years }
    return { status: 200, body: { data: [] } }
  })
}

describe('classes & years', () => {
  it('shows years and terms in the school calendar', async () => {
    api(person(['academic.view', 'academic.manage']))
    renderApp('/academic')
    expect(await screen.findByText('2019 E.C.')).toBeInTheDocument()
    expect(screen.getByText('Current')).toBeInTheDocument()
    // The demo school in tests is Ethiopian, DD/MM/YYYY.
    expect(
      screen.getByText('01/01/2019 E.C. – 30/10/2019 E.C.')
    ).toBeInTheDocument()
    expect(screen.getByText('Semester 1')).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Add school year' })
    ).toBeInTheDocument()
  })

  it('is read-only for people who may only look', async () => {
    api(person(['academic.view']))
    renderApp('/academic')
    expect(await screen.findByText('2019 E.C.')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Add school year' })).toBeNull()
    expect(screen.queryByRole('button', { name: 'Make current' })).toBeNull()
  })

  it('does not exist when the person may not see it', async () => {
    api(person([]))
    renderApp('/academic')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })
})
