import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { clearStored } from '@/lib/offline-store'

const setup = (staff: boolean) => ({
  settings: {
    template: 'classic',
    valid_until: null,
    back_text: null,
    contact: null,
  },
  default_valid_until: '2027-07-31',
  sections: [{ id: 'g4a', label: 'Grade 4 A' }],
  staff,
})

type Call = { path: string; method: string; body: unknown }

function server(staff = true) {
  const who = me()
  const person = {
    ...who,
    modules: ['idcards'],
    access: { ...who.access, is_owner: false, permissions: ['idcards.print'] },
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
    if (path === '/idcards/setup') return { status: 200, body: setup(staff) }
    if (path === '/idcards/settings')
      return {
        status: 200,
        body: { ...setup(staff).settings, template: 'vertical' },
      }
    if (path.startsWith('/idcards/students'))
      return {
        status: 200,
        body: {
          data: [
            { id: 's1', name: 'Amina Otieno', number: 'SUN-0001', photo: true },
            {
              id: 's2',
              name: 'Brian Otieno',
              number: 'SUN-0002',
              photo: false,
            },
          ],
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

describe('ID cards', () => {
  it('prints the picked students of a class on A4 sheets', async () => {
    const calls = server()
    renderApp('/id-cards')
    await userEvent.click(
      await screen.findByRole('combobox', { name: 'Cards for' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Grade 4 A' })
    )
    expect(
      await screen.findByText(
        '1 without a photo: initials are printed instead.'
      )
    ).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Print 2 cards' })).toBeEnabled()

    await userEvent.click(
      screen.getByRole('checkbox', { name: /Brian Otieno/ })
    )
    await userEvent.click(screen.getByRole('combobox', { name: 'Paper' }))
    await userEvent.click(
      await screen.findByRole('option', {
        name: 'A4 sheets to cut out (two-sided)',
      })
    )
    await userEvent.click(screen.getByRole('button', { name: 'Print 1 card' }))
    await waitFor(() =>
      expect(
        calls.some(
          (c) => c.path === '/idcards/pdf?section=g4a&layout=A4&only=s1'
        )
      ).toBe(true)
    )
  })

  it('offers staff cards only to people who may see staff', async () => {
    server(false)
    renderApp('/id-cards')
    await userEvent.click(
      await screen.findByRole('combobox', { name: 'Cards for' })
    )
    expect(
      await screen.findByRole('option', { name: 'Grade 4 A' })
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('option', { name: 'Staff' })
    ).not.toBeInTheDocument()
  })

  it('saves the card design', async () => {
    const calls = server()
    renderApp('/id-cards')
    expect(
      await screen.findByText(
        'Empty = the end of the current school year (24/11/2019 E.C.).'
      )
    ).toBeInTheDocument()
    await userEvent.click(screen.getByRole('combobox', { name: 'Template' }))
    await userEvent.click(
      await screen.findByRole('option', {
        name: 'Upright (photo in the middle)',
      })
    )
    await userEvent.type(
      screen.getByLabelText('Phone or address on the back'),
      '+254 700'
    )
    await userEvent.click(screen.getByRole('button', { name: 'Save design' }))
    await waitFor(() =>
      expect(calls.find((c) => c.path === '/idcards/settings')?.body).toEqual({
        template: 'vertical',
        valid_until: null,
        back_text: '',
        contact: '+254 700',
      })
    )
  })
})
