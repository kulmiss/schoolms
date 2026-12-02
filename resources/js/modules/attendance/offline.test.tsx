import { me, mockApi, renderApp } from '@/test/render'
import { act, cleanup, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it } from 'vitest'
import { clearStored, readStored, writeStored } from '@/lib/offline-store'
import './boot'

const statuses = [
  {
    id: 'st-p',
    key: 'present',
    name: 'Present',
    code: 'P',
    color: 'green',
    counts_as: 'present',
    is_active: true,
  },
  {
    id: 'st-a',
    key: 'absent',
    name: 'Absent',
    code: 'A',
    color: 'red',
    counts_as: 'absent',
    is_active: true,
  },
]
const students = [
  { id: 's1', name: 'Amina Otieno', number: null, photo: null, mark: null },
  { id: 's2', name: 'Brian Otieno', number: null, photo: null, mark: null },
]

type Call = { path: string; method: string; body: Record<string, unknown> }

function teacher() {
  const base = me()
  return {
    ...base,
    modules: ['attendance'],
    access: {
      ...base.access,
      is_owner: false,
      permissions: ['attendance.view', 'attendance.take'],
    },
  }
}

/** A server that can be "unplugged"; it answers like the real one. */
function server() {
  const person = teacher()
  const state = {
    online: true,
    version: 0,
    reject: null as string | null,
    sentLate: null as string | null,
  }
  const calls: Call[] = []
  mockApi((path, init) => {
    const method = init.method ?? 'GET'
    if (!state.online) throw new TypeError('Failed to fetch')
    const body = init.body
      ? (JSON.parse(String(init.body)) as Record<string, unknown>)
      : {}
    calls.push({ path, method, body })
    if (path === '/auth/session') return { status: 200, body: { me: person } }
    if (path === '/attendance/sections')
      return {
        status: 200,
        body: {
          mode: 'daily',
          today: '2026-09-08',
          data: [{ id: 'sec1', label: 'Grade 1 A' }],
        },
      }
    if (path === '/attendance/sheet' && method === 'PUT') {
      if (state.reject) return { status: 409, body: { message: state.reject } }
      state.version += 1
    }
    if (path.startsWith('/attendance/sheet'))
      return {
        status: 200,
        body: {
          mode: 'daily',
          date: '2026-09-08',
          today: '2026-09-08',
          closed: null,
          holiday: null,
          locked: null,
          section: { id: 'sec1', label: 'Grade 1 A' },
          lesson: null,
          taken:
            state.version === 0
              ? null
              : {
                  version: state.version,
                  at: '2026-09-08T07:00:00Z',
                  changed_at: `2026-09-08T07:0${state.version}:00Z`,
                  sent_late: state.sentLate,
                  counts: { present: 1, absent: 1, late: 0, excused: 0 },
                },
          statuses,
          students,
        },
      }
    return { status: 200, body: { data: [] } }
  })
  return { state, calls, person }
}

beforeEach(async () => {
  await clearStored()
})

describe('attendance without internet', () => {
  it('explains when a page was never loaded on this phone', async () => {
    const { state } = server()
    renderApp('/today')
    await screen.findByRole('heading', { name: 'Today' })
    state.online = false
    cleanup()
    renderApp('/attendance')
    expect(
      await screen.findByText(
        'No internet, and this page has no copy on this phone yet. Open it once while online.'
      )
    ).toBeInTheDocument()
  })

  it('keeps the save on the phone and sends it once when the internet is back', async () => {
    const { state, calls } = server()
    renderApp('/attendance')
    const brian = await screen.findByRole('radiogroup', {
      name: 'Mark for Brian Otieno',
    })

    state.online = false
    await userEvent.click(within(brian).getByRole('radio', { name: 'Absent' }))
    await userEvent.click(
      screen.getByRole('button', { name: 'Save attendance' })
    )
    expect(
      await screen.findByText(
        'No internet. Saved on this phone; it will be sent when you are online.'
      )
    ).toBeInTheDocument()
    expect(
      await screen.findByText('1 list is waiting to be sent.')
    ).toBeInTheDocument()
    expect(screen.getByText(/Saved on this phone at /)).toBeInTheDocument()
    // The phone's copy is what the teacher sees.
    expect(
      within(
        screen.getByRole('radiogroup', { name: 'Mark for Brian Otieno' })
      ).getByRole('radio', { name: 'Absent' })
    ).toHaveAttribute('aria-checked', 'true')
    expect(calls.filter((c) => c.method === 'PUT')).toHaveLength(0)

    state.online = true
    await act(async () => {
      window.dispatchEvent(new Event('online'))
    })
    await waitFor(() =>
      expect(
        screen.queryByText('1 list is waiting to be sent.')
      ).not.toBeInTheDocument()
    )
    const puts = calls.filter((c) => c.method === 'PUT')
    expect(puts).toHaveLength(1)
    expect(puts[0]?.body).toMatchObject({
      section: 'sec1',
      date: '2026-09-08',
      base_version: 0,
      marks: [
        { student: 's1', status: 'st-p', note: null },
        { student: 's2', status: 'st-a', note: null },
      ],
    })
    expect(puts[0]?.body.client_id).toMatch(/^[0-9a-f-]{36}$/)
    // The phone says when it kept the list (Q22: it may arrive after its day).
    const savedAt = String(puts[0]?.body.saved_at)
    expect(savedAt).toMatch(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/)
    expect(Math.abs(Date.parse(savedAt) - Date.now())).toBeLessThan(60_000)
  })

  it('shows when a list arrived late from a phone', async () => {
    const { state } = server()
    state.version = 1
    state.sentLate = '2026-09-07T20:59:00Z'
    renderApp('/attendance')
    expect(
      await screen.findByText(
        /^Sent late: saved on the phone without internet at /
      )
    ).toBeInTheDocument()
  })

  it('shows the list saved on the phone when it is opened offline', async () => {
    const { state } = server()
    renderApp('/attendance')
    expect(await screen.findByText('Amina Otieno')).toBeInTheDocument()

    state.online = false
    cleanup()
    renderApp('/attendance')
    expect(
      await screen.findByText(
        'No internet: this is the list saved on this phone.'
      )
    ).toBeInTheDocument()
  })

  it('says when the school refuses a waiting copy and lets the teacher remove it', async () => {
    const { state, person } = server()
    renderApp('/attendance')
    await screen.findByText('Amina Otieno')
    state.online = false
    await userEvent.click(
      screen.getByRole('button', { name: 'Save attendance' })
    )
    await screen.findByText('1 list is waiting to be sent.')

    state.online = true
    state.reject =
      'Someone changed this list after you opened it. Reload the page to see it.'
    await act(async () => {
      window.dispatchEvent(new Event('online'))
    })
    expect(
      await screen.findByText(
        /The school did not take the copy saved on this phone: Someone changed this list/
      )
    ).toBeInTheDocument()
    expect(
      screen.getByText(
        '1 list was not taken by the school. Open it to see why.'
      )
    ).toBeInTheDocument()

    await userEvent.click(
      screen.getByRole('button', { name: "Remove the phone's copy" })
    )
    await waitFor(() =>
      expect(
        screen.queryByText(/not taken by the school/)
      ).not.toBeInTheDocument()
    )
    const key = `${person.user.id}:${person.current_school}:attendance.outbox`
    expect(await readStored(key)).toEqual([])
  })

  it('opens the app offline with the last sign-in, and keeps waiting saves when the sign-in ends', async () => {
    const { state, person } = server()
    renderApp('/attendance')
    await screen.findByText('Amina Otieno')
    const key = `${person.user.id}:${person.current_school}:attendance.outbox`
    const waiting = [
      {
        id: 'x',
        query: { section: 'other', date: '2026-09-07' },
        label: 'Grade 2 A',
        marks: [],
        base_version: 0,
        saved_at: '2026-09-07T07:00:00Z',
        error: null,
      },
    ]
    await writeStored(key, waiting)

    state.online = false
    cleanup()
    renderApp('/attendance')
    expect(await screen.findAllByText('Amina Otieno')).not.toHaveLength(0)

    // Signed out elsewhere: the waiting save stays for when this person signs in again.
    mockApi((path) =>
      path === '/auth/session'
        ? { status: 200, body: { me: null } }
        : { status: 200, body: {} }
    )
    cleanup()
    renderApp('/sign-in')
    await waitFor(async () =>
      expect(await readStored('session.me')).toBeUndefined()
    )
    expect(await readStored(key)).toEqual(waiting)
  })
})
