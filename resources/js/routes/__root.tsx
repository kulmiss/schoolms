import { type QueryClient } from '@tanstack/react-query'
import { createRootRouteWithContext, Outlet } from '@tanstack/react-router'
import { Toaster } from '@/components/ui/sonner'
import { InstallPrompt } from '@/components/install-prompt'
import { NavigationProgress } from '@/components/navigation-progress'
import { GeneralError, NotFoundError } from '@/features/errors/error-page'

export const Route = createRootRouteWithContext<{
  queryClient: QueryClient
}>()({
  component: () => (
    <>
      <NavigationProgress />
      <Outlet />
      <Toaster duration={5000} />
      <InstallPrompt />
    </>
  ),
  notFoundComponent: NotFoundError,
  errorComponent: GeneralError,
})
