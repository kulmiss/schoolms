import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { tourKey } from './tour-steps'

const base = me()
const steps = (done: Record<string, boolean>) => [
  { key: 'core.tour', link: null, done: done['core.tour'] ?? false },
  { key: 'core.setup', link: '/setup', done: done['core.setup'] ?? false },
  {
    key: 'core.install',
    link: '/help/install-the-app',
    done: done['core.install'] ?? false,
  },
]

function api(
  state: { hidden?: boolean; done?: Record<string, boolean> },
  sent: unknown[] = [],
  extra: Record<string, unknown> = {}
) {
  return mockApi((path, init) => {
    if (path === '/auth/session')
      return { status: 200, body: { me: { ...base, ...extra } } }
    if (path === '/onboarding') {
      if (init.method === 'POST') {
        const body = JSON.parse(String(init.body)) as {
          done?: string
          hidden?: boolean
        }
        sent.push(body)
        if (body.done)
          state.done = { ...state.done, [`core.${body.done}`]: true }
        if (body.hidden !== undefined) state.hidden = body.hidden
      }
      return {
        status: 200,
        body: {
          steps: steps(state.done ?? {}),
          hidden: state.hidden ?? false,
          tour_seen: state.done?.['core.tour'] ?? false,
        },
      }
    }
    if (path === '/dashboard')
      return { status: 200, body: { currency: 'ETB', widgets: [] } }
    return { status: 200, body: { setup_completed: true } }
  })
}

afterEach(() => {
  vi.restoreAllMocks()
})

describe('getting started', () => {
  it('lists the steps with progress, links and a way to hide it', async () => {
    const sent: unknown[] = []
    api({ done: { 'core.setup': true } }, sent)
    renderApp('/')

    const card = (
      await screen.findByRole('heading', { name: 'Getting started' })
    ).closest('[aria-labelledby]') as HTMLElement
    expect(card).toHaveTextContent('1 of 3 done')
    expect(within(card).getByRole('progressbar')).toHaveAttribute(
      'aria-valuenow',
      '1'
    )
    expect(within(card).getByText('Finish setting up your school')).toHaveClass(
      'line-through'
    )
    expect(within(card).getByRole('link', { name: 'How' })).toHaveAttribute(
      'href',
      '/help/install-the-app'
    )

    await userEvent.click(
      within(card).getByRole('button', { name: 'I installed it' })
    )
    await waitFor(() => expect(card).toHaveTextContent('2 of 3 done'))

    await userEvent.click(within(card).getByRole('button', { name: 'Hide' }))
    await waitFor(() =>
      expect(
        screen.queryByRole('heading', { name: 'Getting started' })
      ).not.toBeInTheDocument()
    )
    expect(sent).toEqual([{ done: 'install' }, { hidden: true }])
  })

  it('shows nothing when every step is done', async () => {
    api({
      done: { 'core.tour': true, 'core.setup': true, 'core.install': true },
    })
    renderApp('/')
    await screen.findByRole('heading', { name: /Welcome/ })
    await waitFor(() =>
      expect(
        screen.queryByRole('heading', { name: 'Getting started' })
      ).not.toBeInTheDocument()
    )
  })

  it('runs the tour through the menu and ticks it when finished or skipped', async () => {
    const sent: unknown[] = []
    api({}, sent)
    renderApp('/')

    await userEvent.click(await screen.findByRole('button', { name: /Start/ }))
    const dialog = await screen.findByRole('dialog')
    expect(dialog).toHaveTextContent(/Step 1 of \d+/)
    expect(dialog).toHaveTextContent('Dashboard')
    expect(within(dialog).getByRole('button', { name: 'Next' })).toHaveFocus()

    await userEvent.click(within(dialog).getByRole('button', { name: 'Next' }))
    expect(await screen.findByRole('dialog')).toHaveTextContent(/Step 2 of/)
    await userEvent.click(
      within(screen.getByRole('dialog')).getByRole('button', { name: 'Back' })
    )
    expect(screen.getByRole('dialog')).toHaveTextContent(/Step 1 of/)

    await userEvent.keyboard('{Escape}')
    await waitFor(() =>
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    )
    expect(sent).toEqual([{ done: 'tour' }])
  })

  it('offers help, the tour and WhatsApp in the person menu', async () => {
    api({ hidden: true }, [], {
      support: { whatsapp: '254700000001', email: '' },
    })
    renderApp('/')

    await userEvent.click(
      await screen.findByRole('button', { name: base.user.name })
    )
    expect(
      await screen.findByRole('menuitem', { name: 'Help centre' })
    ).toHaveAttribute('href', '/help')
    expect(
      screen.getByRole('menuitem', { name: 'WhatsApp us' })
    ).toHaveAttribute('href', 'https://wa.me/254700000001')
    // Hidden list: the menu brings it back.
    await userEvent.click(
      screen.getByRole('menuitem', { name: 'Getting started' })
    )
    expect(
      await screen.findByRole('heading', { name: 'Getting started' })
    ).toBeInTheDocument()
  })

  it('points at the menu place when it is on screen, without looping', async () => {
    // Real browsers give a fresh box object on every read; the tour must not re-render forever.
    vi.spyOn(Element.prototype, 'getBoundingClientRect').mockImplementation(
      () => new DOMRect(0, 100, 200, 32)
    )
    api({})
    renderApp('/')
    await userEvent.click(await screen.findByRole('button', { name: /Start/ }))
    const dialog = await screen.findByRole('dialog')
    expect(dialog).not.toHaveTextContent('open the menu')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Next' }))
    expect(await screen.findByRole('dialog')).toHaveTextContent(/Step 2 of/)
  })

  it('names the tour texts after the menu address', () => {
    expect(tourKey('/')).toBe('dashboard')
    expect(tourKey('/portal/me')).toBe('portal_me')
    expect(tourKey('/lesson-plans')).toBe('lesson_plans')
  })
})
