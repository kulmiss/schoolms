import { me, mockApi, renderApp } from '@/test/render'
import { act, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { clearStored } from '@/lib/offline-store'
import './boot'

// The camera is replaced by buttons that "show" a card.
vi.mock('./qr-scanner', () => ({
  QrScanner: ({ onCode }: { onCode: (code: string) => void }) => (
    <div>
      <button onClick={() => onCode('SMS1:brian')}>show Brian</button>
      <button onClick={() => onCode('SMS1:stranger')}>show stranger</button>
    </div>
  ),
}))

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

type Call = { path: string; method: string; body: Record<string, unknown> }

function person(
  permissions: string[] | null,
  modules = ['attendance', 'attendance.qr', 'attendance.staff']
) {
  const base = me()
  return {
    ...base,
    modules,
    access:
      permissions === null
        ? base.access
        : { ...base.access, is_owner: false, permissions },
  }
}

function server(who: ReturnType<typeof person>) {
  const state = {
    online: true,
    checkin: null as null | { in: string; out: string | null; method: string },
  }
  const calls: Call[] = []
  mockApi((path, init) => {
    if (!state.online) throw new TypeError('Failed to fetch')
    const method = init.method ?? 'GET'
    const body = init.body
      ? (JSON.parse(String(init.body)) as Record<string, unknown>)
      : {}
    calls.push({ path, method, body })
    if (path === '/auth/session') return { status: 200, body: { me: who } }
    if (path === '/attendance/sections')
      return {
        status: 200,
        body: {
          mode: 'daily',
          today: '2026-09-08',
          data: [{ id: 'sec1', label: 'Grade 1 A' }],
        },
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
          taken: null,
          statuses,
          students: [
            {
              id: 's1',
              name: 'Amina Otieno',
              number: null,
              photo: null,
              mark: { status: 'st-a', note: null },
              qr: 'SMS1:amina',
            },
            {
              id: 's2',
              name: 'Brian Otieno',
              number: null,
              photo: null,
              mark: { status: 'st-a', note: null },
              qr: 'SMS1:brian',
            },
          ],
        },
      }
    if (path === '/attendance/scan') {
      if (body.code === 'SMS1:stranger')
        return {
          status: 422,
          body: {
            message: 'This card is not known here. It may be an old card.',
            errors: { code: ['x'] },
          },
        }
      return {
        status: 200,
        body: {
          kind: 'student',
          name: 'Brian Otieno',
          label: 'Grade 1 A',
          result: 'late',
          status: 'Late',
          time: '07:52',
        },
      }
    }
    if (path === '/attendance/cards?section=sec1')
      return {
        status: 200,
        body: {
          section: { id: 'sec1', label: 'Grade 1 A' },
          data: [
            {
              id: 's1',
              name: 'Amina Otieno',
              number: 'HS-2026-0001',
              qr: 'SMS1:amina',
            },
          ],
        },
      }
    if (path === '/attendance/cards/renew')
      return { status: 200, body: { qr: 'SMS1:new' } }
    if (path === '/attendance/staff/me' && method === 'GET')
      return { status: 200, body: { self_allowed: true, today: state.checkin } }
    if (path === '/attendance/staff/me') {
      state.checkin = { in: '07:20', out: null, method: 'self' }
      return { status: 200, body: { result: 'in', today: state.checkin } }
    }
    if (path === '/attendance/today')
      return {
        status: 200,
        body: {
          date: '2026-09-08',
          mode: 'daily',
          closed: null,
          holiday: null,
          classes: [],
          lessons: [],
        },
      }
    if (path === '/attendance/statuses')
      return {
        status: 200,
        body: {
          mode: 'daily',
          settings: { mode: 'daily', late_after: null, staff_self: true },
          data: statuses,
        },
      }
    if (path === '/attendance/settings')
      return {
        status: 200,
        body: { mode: 'daily', late_after: '07:45', staff_self: false },
      }
    return { status: 200, body: { data: [] } }
  })
  return { state, calls }
}

beforeEach(async () => {
  await clearStored()
})

describe('QR cards and the gate', () => {
  it('lets a teacher scan cards into the class list', async () => {
    server(person(['attendance.view', 'attendance.take']))
    renderApp('/attendance')
    await userEvent.click(
      await screen.findByRole('button', { name: 'Scan cards' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'show Brian' })
    )
    expect(await screen.findByText('Brian Otieno: present')).toBeInTheDocument()
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'show stranger' })
    )
    expect(
      await screen.findByText('This card is not for a student in this list.')
    ).toBeInTheDocument()
    await userEvent.click(within(dialog).getByRole('button', { name: 'Done' }))

    const brian = screen.getByRole('radiogroup', {
      name: 'Mark for Brian Otieno',
    })
    const amina = screen.getByRole('radiogroup', {
      name: 'Mark for Amina Otieno',
    })
    expect(
      within(brian).getByRole('radio', { name: 'Present' })
    ).toHaveAttribute('aria-checked', 'true')
    expect(
      within(amina).getByRole('radio', { name: 'Absent' })
    ).toHaveAttribute('aria-checked', 'true')
  })

  it('shows each gate scan, and keeps scans made without internet', async () => {
    const { state, calls } = server(person(null))
    renderApp('/attendance/kiosk')
    await userEvent.click(
      await screen.findByRole('button', { name: 'show Brian' })
    )
    const status = await screen.findByRole('status')
    await waitFor(() => expect(status).toHaveTextContent('Brian Otieno'))
    expect(status).toHaveTextContent('Late · 07:52')

    await userEvent.click(screen.getByRole('button', { name: 'show stranger' }))
    await waitFor(() =>
      expect(status).toHaveTextContent(
        'This card is not known here. It may be an old card.'
      )
    )

    state.online = false
    await userEvent.click(screen.getByRole('button', { name: 'show Brian' }))
    await waitFor(() =>
      expect(status).toHaveTextContent('No internet: scan kept on this device.')
    )
    expect(
      await screen.findByText('1 scan is waiting to be sent.')
    ).toBeInTheDocument()

    state.online = true
    await act(async () => {
      window.dispatchEvent(new Event('online'))
    })
    await waitFor(() =>
      expect(
        screen.queryByText('1 scan is waiting to be sent.')
      ).not.toBeInTheDocument()
    )
    const scans = calls.filter((c) => c.path === '/attendance/scan')
    expect(scans).toHaveLength(3)
    expect(scans[2]?.body.code).toBe('SMS1:brian')
    expect(scans[2]?.body.scanned_at).toMatch(/^\d{4}-\d{2}-\d{2}T/)
  })

  it('takes codes typed by a card reader', async () => {
    const { calls } = server(person(null))
    renderApp('/attendance/kiosk')
    await userEvent.type(
      await screen.findByLabelText('Card code (for a card reader)'),
      'SMS1:brian{Enter}'
    )
    await waitFor(() =>
      expect(
        calls.some(
          (c) => c.path === '/attendance/scan' && c.body.code === 'SMS1:brian'
        )
      ).toBe(true)
    )
  })

  it('prints cards and makes a new code for a lost one', async () => {
    const { calls } = server(person(null))
    renderApp('/attendance')
    await userEvent.click(await screen.findByRole('tab', { name: 'QR cards' }))
    expect(
      await screen.findByRole('img', { name: 'Amina Otieno' })
    ).toBeInTheDocument()
    await userEvent.click(
      screen.getByRole('button', { name: 'New code for Amina Otieno' })
    )
    expect(
      await screen.findByText('New code made. The old card no longer works.')
    ).toBeInTheDocument()
    expect(
      calls.find((c) => c.path === '/attendance/cards/renew')?.body
    ).toEqual({ type: 'student', id: 's1' })
  })

  it('lets staff check in from Today', async () => {
    server(person(['attendance.view', 'attendance.take', 'attendance.checkin']))
    renderApp('/today')
    expect(await screen.findByText('Not checked in today.')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Check in' }))
    expect(await screen.findByText('In at 07:20')).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Check out' })
    ).toBeInTheDocument()
  })

  it('saves the late time and the staff self check-in setting', async () => {
    const { calls } = server(person(null))
    renderApp('/attendance')
    await userEvent.click(
      await screen.findByRole('tab', { name: 'Marks and settings' })
    )
    const late = await screen.findByLabelText('Late after (gate scans)')
    await userEvent.type(late, '07:45')
    await userEvent.click(
      screen.getByRole('switch', {
        name: 'Staff may check in from their own phone',
      })
    )
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/attendance/settings')?.body
      ).toEqual({ late_after: '07:45', staff_self: false })
    )
  })

  it('has no kiosk without the QR feature', async () => {
    server(person(null, ['attendance']))
    renderApp('/attendance/kiosk')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })
})
