import { StrictMode } from 'react'
import ReactDOM from 'react-dom/client'
import {
  QueryCache,
  QueryClient,
  QueryClientProvider,
} from '@tanstack/react-query'
import { RouterProvider, createRouter } from '@tanstack/react-router'
import i18n from '@/i18n'
import { toast } from 'sonner'
import { ApiError, onApiError } from '@/lib/api'
import { sessionQuery } from '@/lib/session'
import { leaveIfViewEnded } from '@/lib/view-as-ended'
// Before any schema is checked (Content Security Policy: no eval).
import '@/lib/zod-setup'
import { DirectionProvider } from './context/direction-provider'
import { FontProvider } from './context/font-provider'
import { ThemeProvider } from './context/theme-provider'
import { routeTree } from './routeTree.gen'

// Each module may have a boot.ts (for example to register offline sending); loaded once at start.
import.meta.glob('./modules/*/boot.ts', { eager: true })

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: (failureCount, error) =>
        !(
          error instanceof ApiError &&
          [401, 403, 404, 422].includes(error.status)
        ) && failureCount < 2,
      refetchOnWindowFocus: import.meta.env.PROD,
      staleTime: 10 * 1000,
    },
  },
  queryCache: new QueryCache({
    onError: (error) => {
      if (error instanceof ApiError && error.status >= 500) {
        toast.error(i18n.t('app.error'))
      }
    },
  }),
})

const router = createRouter({
  routeTree,
  context: { queryClient },
  defaultPreload: 'intent',
  defaultPreloadStaleTime: 0,
})

declare module '@tanstack/react-router' {
  interface Register {
    router: typeof router
  }
}

// Signed out (expired session, idle sign-out) or 2-step required: send the person to the right page.
onApiError((error) => {
  if (error.status === 401) {
    queryClient.setQueryData(sessionQuery.queryKey, null)
    if (error.code === 'idle_timeout') toast.info(error.message)
    void router.navigate({
      to: '/sign-in',
      search: { redirect: router.history.location.href },
    })
  }
  if (leaveIfViewEnded(error)) return
  if (error.code === 'two_factor_setup_required') {
    toast.info(error.message)
    const inAdmin = router.state.location.pathname.startsWith('/admin')
    void router.navigate({
      to: inAdmin ? '/admin/security' : '/settings/security',
    })
  }
})

const rootElement = document.getElementById('app')

if (rootElement && !rootElement.innerHTML) {
  ReactDOM.createRoot(rootElement).render(
    <StrictMode>
      <QueryClientProvider client={queryClient}>
        <ThemeProvider>
          <FontProvider>
            <DirectionProvider>
              <RouterProvider router={router} />
            </DirectionProvider>
          </FontProvider>
        </ThemeProvider>
      </QueryClientProvider>
    </StrictMode>
  )
}

if ('serviceWorker' in navigator && import.meta.env.PROD) {
  window.addEventListener('load', () => {
    void navigator.serviceWorker.register('/sw.js', { scope: '/' })
  })
}
