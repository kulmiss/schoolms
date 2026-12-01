import { createFileRoute, notFound, redirect } from '@tanstack/react-router'
import { sessionQuery } from '@/lib/session'
import { AdminLayout } from '@/components/layout/admin-layout'

export const Route = createFileRoute('/admin')({
  beforeLoad: async ({ context, location }) => {
    const me = await context.queryClient.ensureQueryData(sessionQuery)
    if (!me) {
      throw redirect({ to: '/sign-in', search: { redirect: location.href } })
    }
    // Not SchoolMS staff: Super Admin does not exist for them.
    if (!me.user.platform_role) throw notFound()
    // Staff must turn on 2-step sign-in before anything else.
    if (
      !me.user.two_factor_enabled &&
      location.pathname !== '/admin/security'
    ) {
      throw redirect({ to: '/admin/security' })
    }
  },
  component: AdminLayout,
})
