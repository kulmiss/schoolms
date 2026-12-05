import { directionFor } from '@/i18n'
import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

const guest = { status: 200, body: { me: null } }

describe('sign in', () => {
  it('sends guests to the sign-in page', async () => {
    mockApi(() => guest)
    renderApp('/')
    expect(
      await screen.findByRole('heading', { name: 'Sign in to SchoolMS' })
    ).toBeInTheDocument()
  })

  it('shows the server error under the right field', async () => {
    mockApi((path) =>
      path === '/auth/session'
        ? guest
        : {
            status: 422,
            body: {
              message: 'x',
              errors: {
                login: ['These credentials do not match our records.'],
              },
            },
          }
    )
    renderApp('/sign-in')
    await userEvent.type(
      await screen.findByLabelText('Email, phone or username'),
      'amina'
    )
    await userEvent.type(screen.getByLabelText('Password'), 'wrong')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
    expect(
      await screen.findByText('These credentials do not match our records.')
    ).toBeInTheDocument()
    expect(screen.getByLabelText('Email, phone or username')).toHaveAttribute(
      'aria-invalid',
      'true'
    )
  })

  it('sends the CSRF token and goes to the 2-step page when asked', async () => {
    const fetchMock = mockApi((path) =>
      path === '/auth/session'
        ? guest
        : { status: 200, body: { two_factor: true } }
    )
    renderApp('/sign-in')
    await userEvent.type(
      await screen.findByLabelText('Email, phone or username'),
      'owner1'
    )
    await userEvent.type(screen.getByLabelText('Password'), 'secret-pass')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
    expect(
      await screen.findByRole('heading', { name: '2-step sign-in' })
    ).toBeInTheDocument()
    const loginCall = fetchMock.mock.calls.find(
      ([url]) => url === '/api/v1/auth/login'
    )
    expect(
      (loginCall?.[1]?.headers as Record<string, string>)['X-XSRF-TOKEN']
    ).toBe('test-token')
  })

  it('fills in the login from the link (the live demo logins on the landing page)', async () => {
    mockApi(() => guest)
    renderApp('/sign-in?login=demo.teacher1')
    expect(
      await screen.findByLabelText('Email, phone or username')
    ).toHaveValue('demo.teacher1')
    expect(screen.getByLabelText('Password')).toHaveValue('')
  })

  it('shows a friendly message for a Google error in the link', async () => {
    mockApi(() => guest)
    renderApp('/sign-in?error=no_account')
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'No account found. Ask your school to invite you.'
    )
  })
})

describe('signed in', () => {
  it('shows the shadcn-admin layout with the allowed menu, and sends the school', async () => {
    const fetchMock = mockApi((path) => {
      if (path === '/auth/session') return { status: 200, body: { me: me() } }
      if (path === '/school')
        return { status: 200, body: { setup_completed: false } }
      return { status: 404, body: {} }
    })
    renderApp('/')
    expect(
      await screen.findByRole('heading', { name: 'Welcome, Amina Yusuf' })
    ).toBeInTheDocument()
    expect(
      await screen.findByText('Finish setting up your school')
    ).toBeInTheDocument()
    expect(screen.getAllByText('Hillside School').length).toBeGreaterThan(0)
    expect(
      screen.getAllByRole('link', { name: 'Roles' }).length
    ).toBeGreaterThan(0)
    await waitFor(() => {
      const schoolCall = fetchMock.mock.calls.find(
        ([url]) => url === '/api/v1/school'
      )
      expect(
        (schoolCall?.[1]?.headers as Record<string, string>)['X-School']
      ).toBe('s1')
    })
  })

  it('hides pages the person may not use', async () => {
    mockApi((path) =>
      path === '/auth/session'
        ? {
            status: 200,
            body: {
              me: me({
                access: {
                  is_owner: false,
                  roles: ['parent'],
                  permissions: [],
                  fields: {},
                },
              }),
            },
          }
        : { status: 403, body: {} }
    )
    renderApp('/roles')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })

  it('asks people in several schools to choose one', async () => {
    mockApi(() => ({
      status: 200,
      body: {
        me: me({
          current_school: null,
          access: null,
          schools: [
            { id: 'a', name: 'School A', code: 'A' },
            { id: 'b', name: 'School B', code: 'B' },
          ],
        }),
      },
    }))
    renderApp('/')
    expect(
      await screen.findByRole('button', { name: 'School B' })
    ).toBeInTheDocument()
  })

  it('lists people in the shadcn data table', async () => {
    mockApi((path) => {
      if (path === '/auth/session') return { status: 200, body: { me: me() } }
      if (path === '/members')
        return {
          status: 200,
          body: {
            data: [
              {
                id: 'm1',
                name: 'Halima Noor',
                username: 'halima',
                email: null,
                phone: null,
                status: 'active',
                is_owner: false,
                roles: [{ role: 'r', name: 'Teacher', branch: null }],
              },
            ],
          },
        }
      return { status: 404, body: {} }
    })
    renderApp('/members')
    expect(await screen.findByText('Halima Noor')).toBeInTheDocument()
    expect(screen.getByText('Teacher')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /Invite/ })).toBeInTheDocument()
  })
})

describe('activity log and recycle bin', () => {
  it('shows the menu items and log rows in the school calendar', async () => {
    mockApi((path) => {
      if (path === '/auth/session') return { status: 200, body: { me: me() } }
      if (path === '/activity')
        return {
          status: 200,
          body: {
            data: [
              {
                id: 7,
                at: '2026-09-11T06:30:00Z',
                actor: { name: 'Amina Yusuf' },
                action: 'branch.created',
                subject: { type: 'branch', id: 'b1', label: 'North' },
                changes: { email: { masked: true }, code: { new: 'NORTH' } },
                ip: '10.0.0.1',
              },
            ],
            next_before: null,
          },
        }
      return { status: 404, body: {} }
    })
    renderApp('/activity')
    expect(await screen.findByText('Added branch “North”')).toBeInTheDocument()
    // Addis Ababa is UTC+3; 11 Sep 2026 is 1 Meskerem 2019 E.C.
    // Shown in the "When" column and, for phones, under the sentence.
    expect(screen.getAllByText('01/01/2019 E.C. 09:30')).toHaveLength(2)
    expect(screen.getByText('(hidden)')).toBeInTheDocument()
    expect(screen.getByText('10.0.0.1')).toBeInTheDocument()
    expect(
      screen.getAllByRole('link', { name: 'Recycle bin' }).length
    ).toBeGreaterThan(0)
  })

  it('restores, and deletes forever only after typing CONFIRM', async () => {
    const item = {
      id: 'b1',
      type: 'branch',
      label: 'North',
      deleted_at: '2026-11-30T08:00:00Z',
      deleted_by: 'Amina Yusuf',
      purge_on: '2026-12-30T08:00:00Z',
      can_restore: true,
      can_delete_forever: true,
    }
    const fetchMock = mockApi((path, init) => {
      if (path === '/auth/session') return { status: 200, body: { me: me() } }
      if (path === '/recycle-bin')
        return {
          status: 200,
          body: {
            data: [
              { key: 'branch', label: 'Branches', count: 1 },
              { key: 'role', label: 'Roles', count: 0 },
            ],
            keep_days: 30,
          },
        }
      if (path.startsWith('/recycle-bin/branch?'))
        return {
          status: 200,
          body: {
            data: [item],
            meta: { current_page: 1, last_page: 1, total: 1 },
          },
        }
      if (path.startsWith('/recycle-bin/branch/b1'))
        return { status: 200, body: { ok: true, method: init.method } }
      return { status: 404, body: {} }
    })
    renderApp('/recycle-bin')
    expect(await screen.findByText('North')).toBeInTheDocument()
    expect(screen.getByRole('tab', { name: /Branches/ })).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Restore' }))
    await waitFor(() =>
      expect(
        fetchMock.mock.calls.some(
          ([url, init]) =>
            url === '/api/v1/recycle-bin/branch/b1/restore' &&
            init?.method === 'POST'
        )
      ).toBe(true)
    )

    await userEvent.click(
      screen.getByRole('button', { name: 'Delete forever' })
    )
    const dialog = await screen.findByRole('alertdialog')
    const confirmButton = within(dialog).getByRole('button', {
      name: 'Delete forever',
    })
    expect(confirmButton).toBeDisabled()
    await userEvent.type(
      within(dialog).getByLabelText('Type CONFIRM'),
      'confirm'
    )
    expect(confirmButton).toBeDisabled()
    await userEvent.clear(within(dialog).getByLabelText('Type CONFIRM'))
    await userEvent.type(
      within(dialog).getByLabelText('Type CONFIRM'),
      'CONFIRM'
    )
    expect(confirmButton).toBeEnabled()
    await userEvent.click(confirmButton)
    await waitFor(() => {
      const call = fetchMock.mock.calls.find(
        ([url, init]) =>
          url === '/api/v1/recycle-bin/branch/b1' && init?.method === 'DELETE'
      )
      expect(JSON.parse(String(call?.[1]?.body))).toEqual({
        confirm: 'CONFIRM',
      })
    })
  })
})

describe('recycle bin tabs', () => {
  it('opens the first kind that holds something', async () => {
    const fetchMock = mockApi((path) => {
      if (path === '/auth/session') return { status: 200, body: { me: me() } }
      if (path === '/recycle-bin')
        return {
          status: 200,
          body: {
            data: [
              { key: 'branch', label: 'Branches', count: 0 },
              { key: 'role', label: 'Roles', count: 1 },
            ],
            keep_days: 30,
          },
        }
      return {
        status: 200,
        body: { data: [], meta: { current_page: 1, last_page: 1, total: 0 } },
      }
    })
    renderApp('/recycle-bin')
    expect(
      await screen.findByRole('tab', { name: /Roles/, selected: true })
    ).toBeInTheDocument()
    expect(
      fetchMock.mock.calls.some(
        ([url]) => url === '/api/v1/recycle-bin/role?page=1'
      )
    ).toBe(true)
    expect(screen.getAllByText('Page 1 of 1').length).toBeGreaterThan(0)
  })
})

describe('module menus', () => {
  it('shows the menu items of modules that are on', async () => {
    mockApi((path) =>
      path === '/auth/session'
        ? {
            status: 200,
            body: {
              me: me({
                modules: ['students'],
                menu: [
                  {
                    key: 'students',
                    module: 'students',
                    label: 'nav.groups.people',
                    path: '/students',
                    icon: 'graduation',
                    group: 'people',
                  },
                ],
              }),
            },
          }
        : { status: 200, body: { setup_completed: true } }
    )
    renderApp('/')
    expect(
      (await screen.findAllByRole('link', { name: 'Students & staff' })).length
    ).toBeGreaterThan(0)
  })
})

describe('languages', () => {
  it('knows right-to-left languages', () => {
    expect(directionFor('ar')).toBe('rtl')
    expect(directionFor('ar-SA')).toBe('rtl')
    expect(directionFor('en')).toBe('ltr')
    expect(directionFor('am')).toBe('ltr')
  })
})
