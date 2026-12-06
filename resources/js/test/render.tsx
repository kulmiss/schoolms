import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import {
  RouterProvider,
  createMemoryHistory,
  createRouter,
} from '@tanstack/react-router'
import { routeTree } from '@/routeTree.gen'
import { render } from '@testing-library/react'
import { vi } from 'vitest'
import { setSchool } from '@/lib/api'
import { DirectionProvider } from '@/context/direction-provider'
import { FontProvider } from '@/context/font-provider'
import { ThemeProvider } from '@/context/theme-provider'

type Handler = (
  path: string,
  init: RequestInit
) => { status: number; body?: unknown }

/** Fake server: each call goes to the handler with the API path (without /api/v1). */
export function mockApi(handler: Handler) {
  const fetchMock = vi.fn(async (input: string, init: RequestInit = {}) => {
    if (input === '/sanctum/csrf-cookie') {
      document.cookie = 'XSRF-TOKEN=test-token'
      return new Response(null, { status: 204 })
    }
    const { status, body } = handler(input.replace('/api/v1', ''), init)
    return new Response(body === undefined ? null : JSON.stringify(body), {
      status,
      headers: { 'Content-Type': 'application/json' },
    })
  })
  vi.stubGlobal('fetch', fetchMock)
  return fetchMock
}

/** Renders the whole app (real routes and layout) at a path. */
export function renderApp(path: string) {
  setSchool(null)
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })
  const router = createRouter({
    routeTree,
    context: { queryClient },
    history: createMemoryHistory({ initialEntries: [path] }),
  })
  render(
    <QueryClientProvider client={queryClient}>
      <ThemeProvider>
        <FontProvider>
          <DirectionProvider>
            <RouterProvider router={router} />
          </DirectionProvider>
        </FontProvider>
      </ThemeProvider>
    </QueryClientProvider>
  )
  return router
}

export const me = (overrides: Record<string, unknown> = {}) => ({
  user: {
    id: 'u1',
    name: 'Amina Yusuf',
    email: 'amina@example.com',
    phone: null,
    username: 'amina',
    locale: 'en',
    two_factor_enabled: false,
    is_platform_staff: false,
    platform_role: null,
  },
  schools: [{ id: 's1', name: 'Hillside School', code: 'HS' }],
  current_school: 's1',
  school: {
    timezone: 'Africa/Addis_Ababa',
    calendar: 'ethiopian',
    date_format: 'DD/MM/YYYY',
    currency: 'ETB',
    status: 'active',
    week_start: 1,
    weekend_days: [0, 6],
  },
  modules: [],
  menu: [],
  access: {
    is_owner: true,
    roles: ['owner'],
    permissions: [
      'members.view',
      'roles.manage',
      'branches.manage',
      'school.settings.manage',
      'activity.view',
      'recycle.view',
      'recycle.restore',
    ],
    fields: {},
  },
  ...overrides,
})

/** Renders one component with a signed-in person in the session (no router). */
export function renderWithSession(person: unknown, ui: React.ReactElement) {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false, staleTime: Infinity } },
  })
  queryClient.setQueryData(['session'], person)
  return render(
    <QueryClientProvider client={queryClient}>{ui}</QueryClientProvider>
  )
}
