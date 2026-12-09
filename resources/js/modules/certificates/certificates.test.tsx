import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { clearStored } from '@/lib/offline-store'

const templates = {
  data: [
    {
      id: 'tc',
      kind: 'certificate',
      name: 'Certificate of achievement',
      title: 'Certificate of Achievement',
      body: 'of {class}, for excellent work.',
      signers: ['Principal'],
      paper: 'A4',
      built_in: true,
    },
    {
      id: 'tl',
      kind: 'letter',
      name: 'Study letter',
      title: 'To whom it may concern',
      body: '{student_name} is a student.',
      signers: ['Principal'],
      paper: 'A4',
      built_in: true,
    },
  ],
  placeholders: ['student_name', 'class', 'today'],
  sections: [{ id: 'g4a', label: 'Grade 4 A' }],
}

const issue = (id: string, number: string, revoked = false) => ({
  id,
  number,
  kind: 'letter',
  title: 'To whom it may concern',
  paper: 'A4',
  issued_on: '2026-10-20',
  student: { id: 's1', name: 'Amina Otieno', number: 'SUN-0001' },
  revoked: revoked ? { at: '2026-10-21T08:00:00Z', reason: 'Typo' } : null,
})

type Call = { path: string; method: string; body: unknown }

function server(permissions: string[]) {
  const who = me()
  const person = {
    ...who,
    modules: ['certificates'],
    access: { ...who.access, is_owner: false, permissions },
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
    if (path === '/certificates/templates' && method === 'GET')
      return { status: 200, body: templates }
    if (path === '/certificates/templates' && method === 'POST')
      return {
        status: 422,
        body: {
          message: 'Unknown placeholder: {oops}. Use the buttons to add one.',
          errors: {
            body: ['Unknown placeholder: {oops}. Use the buttons to add one.'],
          },
        },
      }
    if (path.startsWith('/certificates/students'))
      return {
        status: 200,
        body: {
          data: [
            {
              id: 's1',
              name: 'Amina Otieno',
              number: 'SUN-0001',
              status: 'active',
            },
            {
              id: 's2',
              name: 'Brian Otieno',
              number: 'SUN-0002',
              status: 'active',
            },
          ],
        },
      }
    if (path === '/certificates' && method === 'POST')
      return {
        status: 201,
        body: {
          data: [issue('i1', 'LET-2026-0001'), issue('i2', 'LET-2026-0002')],
        },
      }
    if (path.endsWith('/revoke'))
      return { status: 200, body: issue('i1', 'LET-2026-0001', true) }
    if (path.startsWith('/certificates?'))
      return {
        status: 200,
        body: {
          data: [
            issue('i1', 'LET-2026-0001'),
            issue('i0', 'LET-2026-0000', true),
          ],
          meta: { page: 1, last_page: 1, total: 2 },
        },
      }
    return { status: 200, body: {} }
  })
  return calls
}

beforeEach(async () => {
  vi.setSystemTime(new Date('2026-10-20T09:00:00Z'))
  await clearStored()
  // PDFs open in a new tab: a stand-in tab keeps the page itself where it is.
  vi.spyOn(window, 'open').mockReturnValue({
    location: { href: '' },
    close: () => undefined,
  } as unknown as Window)
})

describe('certificates', () => {
  it('gives a letter to the picked students of a class', async () => {
    const calls = server([
      'certificates.view',
      'certificates.issue',
      'certificates.manage',
    ])
    renderApp('/certificates')
    await userEvent.click(
      await screen.findByRole('combobox', { name: 'Template' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Study letter' })
    )
    await userEvent.click(screen.getByRole('combobox', { name: 'Class' }))
    await userEvent.click(
      await screen.findByRole('option', { name: 'Grade 4 A' })
    )
    await userEvent.click(
      await screen.findByRole('checkbox', {
        name: 'Pick everyone in this list',
      })
    )
    expect(screen.getByText('2 students picked')).toBeInTheDocument()

    await userEvent.click(
      screen.getByRole('button', { name: 'Give to 2 students' })
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/certificates' && c.method === 'POST')
          ?.body
      ).toEqual({ template: 'tl', students: ['s1', 's2'] })
    )
    expect(
      await screen.findByText('Done: LET-2026-0001 to LET-2026-0002.')
    ).toBeInTheDocument()
    await waitFor(() =>
      expect(
        calls.some((c) => c.path === '/certificates/pdf?issues=i1,i2')
      ).toBe(true)
    )
  })

  it('lists papers given and withdraws one with a reason', async () => {
    const calls = server(['certificates.view', 'certificates.issue'])
    renderApp('/certificates')
    await userEvent.click(await screen.findByRole('tab', { name: 'Given' }))
    expect(await screen.findByText('LET-2026-0001')).toBeInTheDocument()
    expect(screen.getAllByText('Withdrawn')).toHaveLength(1)
    // A withdrawn paper cannot be withdrawn again.
    expect(
      screen.queryByRole('button', { name: 'Withdraw LET-2026-0000' })
    ).not.toBeInTheDocument()

    await userEvent.click(
      screen.getByRole('button', { name: 'Withdraw LET-2026-0001' })
    )
    const dialog = await screen.findByRole('alertdialog')
    const confirm = within(dialog).getByRole('button', { name: 'Withdraw' })
    expect(confirm).toBeDisabled()
    await userEvent.type(within(dialog).getByLabelText('Reason'), 'Wrong name')
    await userEvent.click(confirm)
    await waitFor(() =>
      expect(calls.find((c) => c.path.endsWith('/revoke'))?.body).toEqual({
        reason: 'Wrong name',
      })
    )
  })

  it('adds placeholders with buttons and shows wrong ones', async () => {
    const calls = server([
      'certificates.view',
      'certificates.issue',
      'certificates.manage',
    ])
    renderApp('/certificates')
    await userEvent.click(await screen.findByRole('tab', { name: 'Templates' }))
    await userEvent.click(
      await screen.findByRole('button', { name: 'Add template' })
    )
    const dialog = await screen.findByRole('dialog')
    await userEvent.type(
      within(dialog).getByLabelText('Name (only you see it)'),
      'Fees'
    )
    await userEvent.type(
      within(dialog).getByLabelText('Heading on the paper'),
      'Fees'
    )
    await userEvent.type(within(dialog).getByLabelText('Text'), 'Dear ')
    await userEvent.click(
      within(dialog).getByRole('button', { name: 'Full name' })
    )
    expect(within(dialog).getByLabelText('Text')).toHaveValue(
      'Dear {student_name}'
    )
    await userEvent.type(
      within(dialog).getByLabelText('Signature line 1'),
      'Head'
    )

    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() =>
      expect(
        calls.find(
          (c) => c.path === '/certificates/templates' && c.method === 'POST'
        )?.body
      ).toEqual({
        kind: 'letter',
        name: 'Fees',
        title: 'Fees',
        body: 'Dear {student_name}',
        paper: 'A4',
        signers: ['Head'],
      })
    )
    expect(
      await within(dialog).findByText(
        'Unknown placeholder: {oops}. Use the buttons to add one.'
      )
    ).toBeInTheDocument()
  })

  it('shows only the list to people who may only look', async () => {
    server(['certificates.view'])
    renderApp('/certificates')
    expect(
      await screen.findByRole('tab', { name: 'Given' })
    ).toBeInTheDocument()
    expect(screen.queryByRole('tab', { name: 'Give' })).not.toBeInTheDocument()
    await userEvent.click(screen.getByRole('tab', { name: 'Templates' }))
    expect(await screen.findByText('Study letter')).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Add template' })
    ).not.toBeInTheDocument()
  })
})
