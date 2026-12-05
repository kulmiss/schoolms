import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

const base = me()
const person = (extra: Record<string, unknown> = {}) => ({
  ...base,
  school: { ...base.school, calendar: 'gregorian', timezone: 'Africa/Nairobi' },
  ...extra,
})

function staff(role: 'owner' | 'support') {
  return {
    ...base,
    user: {
      ...base.user,
      platform_role: role,
      is_platform_staff: true,
      two_factor_enabled: true,
    },
  }
}

describe('school side of the Super Admin tools', () => {
  it('tells visitors of the live demo, with a link to the main site', async () => {
    mockApi((path) =>
      path === '/auth/session'
        ? {
            status: 200,
            body: {
              me: person({
                live_demo: { signup_url: 'https://schoolms.example/sign-up' },
              }),
            },
          }
        : { status: 200, body: { setup_completed: true } }
    )
    renderApp('/')

    const banner = (await screen.findByText(/This is the live demo/)).closest(
      '[role=status]'
    ) as HTMLElement
    expect(
      within(banner).getByRole('link', { name: 'Start your own school' })
    ).toHaveAttribute('href', 'https://schoolms.example/sign-up')
  })

  it('shows no demo banner on a real school', async () => {
    mockApi((path) =>
      path === '/auth/session'
        ? { status: 200, body: { me: person({ live_demo: null }) } }
        : { status: 200, body: { setup_completed: true } }
    )
    renderApp('/')
    await screen.findByRole('heading', { name: /Welcome/ })
    expect(screen.queryByText(/This is the live demo/)).not.toBeInTheDocument()
  })

  it('shows the maintenance message and end time', async () => {
    mockApi((path) =>
      path === '/auth/session'
        ? {
            status: 200,
            body: {
              me: person({
                maintenance: {
                  message: 'Updating SchoolMS',
                  until: '2026-12-10T18:00:00Z',
                },
              }),
            },
          }
        : { status: 200, body: { setup_completed: true } }
    )
    renderApp('/')

    const banner = (await screen.findByText(/Updating SchoolMS/)).closest(
      '[role=status]'
    )
    // 18:00 UTC is 21:00 in the school's time zone (Nairobi).
    expect(banner).toHaveTextContent(
      'Updating SchoolMS (until 10/12/2026 21:00)'
    )
  })

  it("lists What's new and marks it seen", async () => {
    let seen = false
    mockApi((path) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: person({ whats_new: 1 }) } }
      if (path === '/whats-new')
        return {
          status: 200,
          body: {
            data: [
              {
                id: 'p1',
                title: 'Dark mode',
                body: 'Line 1\nLine 2',
                published_at: '2026-12-01T10:00:00Z',
                new: true,
              },
            ],
            unread: seen ? 0 : 1,
          },
        }
      if (path === '/whats-new/seen') {
        seen = true
        return { status: 200, body: { unread: 0 } }
      }
      return { status: 200, body: {} }
    })
    renderApp('/whats-new')

    expect(
      await screen.findByRole('heading', { name: /Dark mode/ })
    ).toBeInTheDocument()
    expect(screen.getByText('New')).toBeInTheDocument()
    await waitFor(() => expect(seen).toBe(true))
  })

  it('sends feedback with only the page path and an optional screenshot', async () => {
    let sent: FormData | null = null
    mockApi((path, init) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: person() } }
      if (path === '/feedback') {
        sent = init.body as FormData
        return { status: 201, body: { id: 'f1' } }
      }
      return { status: 200, body: { setup_completed: true } }
    })
    renderApp('/')

    await userEvent.click(
      await screen.findByRole('button', { name: base.user.name })
    )
    await userEvent.click(
      await screen.findByRole('menuitem', { name: 'Send feedback' })
    )
    const dialog = await screen.findByRole('dialog')
    const send = within(dialog).getByRole('button', { name: 'Send' })
    expect(send).toBeDisabled()
    await userEvent.type(
      within(dialog).getByLabelText('Message'),
      'The save button does nothing'
    )
    const shot = new File(['png'], 'shot.png', { type: 'image/png' })
    await userEvent.upload(
      within(dialog).getByLabelText('Screenshot (optional)'),
      shot
    )
    await userEvent.click(send)

    await waitFor(() => expect(sent).not.toBeNull())
    const form = sent as unknown as FormData
    expect(form.get('kind')).toBe('bug')
    expect(form.get('message')).toBe('The save button does nothing')
    expect(form.get('page')).toBe('/')
    expect((form.get('screenshot') as File).name).toBe('shot.png')
  })

  it('lets the owner ask to close only after typing the school code', async () => {
    let asked: unknown = null
    mockApi((path, init) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: person() } }
      if (path === '/billing')
        return {
          status: 200,
          body: {
            plan: { key: 'free', name: 'Free' },
            period: null,
            packs: 0,
            ends_on: null,
            grace_ends_on: null,
            days_left: null,
            read_only: false,
            demo: false,
            usage: [],
            prices: [],
            invoices: [],
            request: null,
          },
        }
      if (path === '/closure' && init.method === 'POST') {
        asked = JSON.parse(String(init.body))
        return { status: 201, body: { id: 'c1' } }
      }
      if (path === '/closure') return { status: 200, body: { request: null } }
      return { status: 404, body: {} }
    })
    renderApp('/settings/billing')

    const code =
      base.schools.find((s) => s.id === base.current_school)?.code ?? ''
    await userEvent.type(
      await screen.findByLabelText('Why do you want to close?'),
      'We are merging with another school.'
    )
    const button = screen.getByRole('button', { name: 'Ask to close' })
    expect(button).toBeDisabled()
    await userEvent.type(
      screen.getByLabelText(`Type your school code (${code}) to confirm`),
      code.toLowerCase()
    )
    await userEvent.click(button)

    await waitFor(() =>
      expect(asked).toEqual({
        reason: 'We are merging with another school.',
        code: code.toLowerCase(),
      })
    )
  })
})

describe('Super Admin tools', () => {
  it('turns maintenance on for all schools with an end time', async () => {
    let saved: Record<string, unknown> | null = null
    mockApi((path, init) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: staff('owner') } }
      if (path === '/platform/maintenance' && init.method === 'PUT') {
        saved = JSON.parse(String(init.body)) as Record<string, unknown>
        return { status: 200, body: { all: { message: 'x', until: null } } }
      }
      if (path === '/platform/maintenance')
        return { status: 200, body: { all: null } }
      return { status: 404, body: {} }
    })
    renderApp('/admin/maintenance')

    const message = await screen.findByLabelText('Message to the schools')
    expect(screen.getByRole('button', { name: 'Turn on' })).toBeDisabled()
    await userEvent.type(message, 'Updating SchoolMS tonight')
    await userEvent.click(screen.getByRole('button', { name: 'Turn on' }))

    await waitFor(() => expect(saved).not.toBeNull())
    expect(saved).toMatchObject({
      on: true,
      message: 'Updating SchoolMS tonight',
    })
    // About 2 hours from now by default.
    const until = Date.parse(String(saved!.until))
    expect(until - Date.now()).toBeGreaterThan(110 * 60_000)
    expect(until - Date.now()).toBeLessThan(121 * 60_000)
  })

  it('approves a closure with the chosen number of days', async () => {
    let answer: unknown = null
    mockApi((path, init) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: staff('owner') } }
      if (
        path.startsWith('/platform/closures?') ||
        path === '/platform/closures'
      )
        return {
          status: 200,
          body: {
            data: [
              {
                id: 'c1',
                school: {
                  id: 's1',
                  name: 'Hillside',
                  code: 'HILL',
                  status: 'active',
                },
                by: { name: 'Amina', email: 'amina@hillside.test' },
                reason: 'Merging',
                status: 'open',
                created_at: '2026-12-01T10:00:00Z',
              },
            ],
          },
        }
      if (path === '/platform/closures/c1') {
        answer = JSON.parse(String(init.body))
        return { status: 200, body: { ok: true } }
      }
      return { status: 404, body: {} }
    })
    renderApp('/admin/closures')

    expect(await screen.findByText('Hillside (HILL)')).toBeInTheDocument()
    await userEvent.click(
      screen.getByRole('combobox', { name: 'Keep the data for' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Keep it (do not delete)' })
    )
    await userEvent.type(
      screen.getByLabelText('Reason (kept in the private log)'),
      'As asked'
    )
    await userEvent.click(
      screen.getByRole('button', { name: 'Close the school' })
    )

    await waitFor(() =>
      expect(answer).toEqual({
        decision: 'approve',
        reason: 'As asked',
        keep_days: null,
      })
    )
  })

  it('support helpers see feedback but not the owner tools', async () => {
    mockApi((path) => {
      if (path === '/auth/session')
        return { status: 200, body: { me: staff('support') } }
      if (path.startsWith('/platform/feedback'))
        return {
          status: 200,
          body: {
            data: [
              {
                id: 'f1',
                school: { id: 's1', name: 'Hillside', code: 'HILL' },
                by: null,
                kind: 'bug',
                message: 'Broken',
                page: '/attendance',
                user_agent: null,
                screenshot: false,
                status: 'new',
                created_at: '2026-12-01T10:00:00Z',
              },
            ],
          },
        }
      return { status: 200, body: {} }
    })
    renderApp('/admin/feedback')

    expect(await screen.findByText('Broken')).toBeInTheDocument()
    expect(
      screen.queryByRole('link', { name: 'Maintenance' })
    ).not.toBeInTheDocument()
    expect(
      screen.queryByRole('link', { name: "What's new" })
    ).not.toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Feedback' })).toBeInTheDocument()
  })
})
