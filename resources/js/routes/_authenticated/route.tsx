import { createFileRoute, redirect } from '@tanstack/react-router'
import { sessionQuery } from '@/lib/session'
import { AuthenticatedLayout } from '@/components/layout/authenticated-layout'

export const Route = createFileRoute('/_authenticated')({
  beforeLoad: async ({ context, location }) => {
    const me = await context.queryClient.ensureQueryData(sessionQuery)
    if (!me) {
      throw redirect({ to: '/sign-in', search: { redirect: location.href } })
    }
    if (!me.current_school) {
      // SchoolMS staff who are not in any school go to Super Admin.
      if (me.user.platform_role && me.schools.length === 0) {
        throw redirect({ to: '/admin' })
      }
      throw redirect({ to: '/choose-school' })
    }
  },
  component: AuthenticatedLayout,
})
