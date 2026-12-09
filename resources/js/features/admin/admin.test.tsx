import { me, mockApi, renderApp } from '@/test/render'
import { screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'

const overview = {
  schools: 12,
  new_schools_30_days: 3,
  demo_schools: 1,
  active_people: 480,
  by_status: { active: 10, read_only: 1, suspended: 1, closed: 0 },
  by_plan: [
    { key: 'free', name: 'Free', schools: 7 },
    { key: 'pro', name: 'Pro', schools: 5 },
  ],
}

function staff(role: 'owner' | 'support' | 'billing', overrides = {}) {
  const base = me()
  return {
    ...base,
    user: {
      ...base.user,
      platform_role: role,
      is_platform_staff: true,
      two_factor_enabled: true,
    },
    ...overrides,
  }
}

function api(person: unknown) {
  return mockApi((path) => {
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/platform/overview') return { status: 200, body: overview }
    if (path === '/auth/login-history')
      return { status: 200, body: { data: [] } }
    return { status: 404, body: {} }
  })
}

describe('Super Admin', () => {
  it('does not exist for people who are not SchoolMS staff', async () => {
    api(me())
    renderApp('/admin')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })

  it('shows the platform numbers and the full menu to the owner', async () => {
    api(staff('owner'))
    renderApp('/admin')
    expect(await screen.findByText('480')).toBeInTheDocument()
    expect(screen.getByText('Schools by plan')).toBeInTheDocument()
    for (const item of [
      'Schools',
      'Plans',
      'Feature switches',
      'Private log',
    ]) {
      expect(
        screen.getAllByRole('link', { name: item }).length
      ).toBeGreaterThan(0)
    }
    expect(
      screen.getAllByRole('link', { name: 'Back to my school' }).length
    ).toBeGreaterThan(0)
  })

  it('hides owner-only pages from support staff', async () => {
    api(staff('support'))
    renderApp('/admin')
    expect(await screen.findByText('480')).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Private log' })).toBeNull()
    expect(screen.queryByRole('link', { name: 'Plans' })).toBeNull()
  })

  it('sends staff without 2-step sign-in to turn it on first', async () => {
    const person = staff('owner')
    api({ ...person, user: { ...person.user, two_factor_enabled: false } })
    renderApp('/admin/plans')
    expect(
      await screen.findByRole('button', { name: 'Turn on' })
    ).toBeInTheDocument()
    expect(screen.getAllByText('2-step sign-in').length).toBeGreaterThan(0)
  })

  it('opens Super Admin for staff who belong to no school', async () => {
    api(
      staff('owner', {
        schools: [],
        current_school: null,
        access: null,
        school: null,
      })
    )
    renderApp('/')
    expect(await screen.findByText('480')).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Back to my school' })).toBeNull()
  })
})

describe('school status', () => {
  it('tells everyone when the school is read-only', async () => {
    const base = me()
    mockApi((path) =>
      path === '/auth/session'
        ? {
            status: 200,
            body: {
              me: { ...base, school: { ...base.school, status: 'read_only' } },
            },
          }
        : { status: 200, body: { setup_completed: true } }
    )
    renderApp('/')
    expect(await screen.findByRole('status')).toHaveTextContent(
      'This school is read-only for now.'
    )
  })
})
