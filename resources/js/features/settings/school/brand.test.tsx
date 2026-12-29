import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

const school = {
  id: 'sch1',
  name: 'Hillside School',
  code: 'HS',
  country: 'KE',
  currency: 'KES',
  timezone: 'Africa/Nairobi',
  calendar: 'gregorian',
  date_format: 'DD/MM/YYYY',
  week_start: 1,
  weekend_days: [0, 6],
  setup_completed: true,
  brand_color: null,
  logo: false,
  settings: {},
}

describe('school logo and colour', () => {
  it('uploads a logo and saves the main colour', async () => {
    const calls: { path: string; method: string; body: unknown }[] = []
    mockApi((path, init) => {
      const method = init.method ?? 'GET'
      calls.push({
        path,
        method,
        body:
          init.body instanceof FormData
            ? init.body
            : init.body
              ? JSON.parse(String(init.body))
              : null,
      })
      if (path === '/auth/session') return { status: 200, body: { me: me() } }
      if (path === '/school' && method === 'PATCH')
        return { status: 200, body: { ...school, brand_color: '#1E40AF' } }
      if (path === '/school') return { status: 200, body: school }
      if (path === '/school/logo') return { status: 200, body: { logo: 'f1' } }
      return { status: 200, body: {} }
    })
    renderApp('/settings')
    expect(
      await screen.findByRole('heading', { name: 'Logo and colour' })
    ).toBeInTheDocument()
    expect(screen.getByText('No logo yet')).toBeInTheDocument()
    expect(screen.getByText('#4F46E5')).toBeInTheDocument()

    const file = new File(['png'], 'logo.png', { type: 'image/png' })
    await userEvent.upload(
      screen.getByLabelText('Logo (JPG, PNG or WebP)'),
      file
    )
    await waitFor(() => {
      const sent = calls.find(
        (c) => c.path === '/school/logo' && c.method === 'POST'
      )?.body
      expect(sent instanceof FormData && (sent.get('logo') as File).name).toBe(
        'logo.png'
      )
    })

    const colour = screen.getByLabelText('Main colour')
    await userEvent.click(colour)
    // A colour picker cannot be typed into: set it like the browser does.
    Object.getOwnPropertyDescriptor(
      HTMLInputElement.prototype,
      'value'
    )?.set?.call(colour, '#1e40af')
    colour.dispatchEvent(new Event('input', { bubbles: true }))
    expect(await screen.findByText('#1E40AF')).toBeInTheDocument()
    const form = colour.closest('form') as HTMLFormElement
    await userEvent.click(
      form.querySelector('button[type="submit"]') as HTMLButtonElement
    )
    await waitFor(() =>
      expect(
        calls.find((c) => c.path === '/school' && c.method === 'PATCH')?.body
      ).toEqual({ brand_color: '#1E40AF' })
    )
  })
})

describe('school settings for someone who may not change them', () => {
  it('goes to their own account page without asking for the school details', async () => {
    const paths: string[] = []
    mockApi((path) => {
      paths.push(path)
      if (path === '/auth/session')
        return {
          status: 200,
          body: {
            me: me({
              access: {
                is_owner: false,
                roles: ['teacher'],
                permissions: [],
                fields: {},
              },
            }),
          },
        }
      return { status: 403, body: { message: 'This action is unauthorized.' } }
    })
    renderApp('/settings')

    expect(
      await screen.findByRole('heading', { name: 'Account' })
    ).toBeInTheDocument()
    expect(paths).not.toContain('/school')
  })
})
