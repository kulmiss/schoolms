import { createFileRoute, notFound } from '@tanstack/react-router'
import { sessionQuery } from '@/lib/session'
import { PlanAndBilling } from '@/features/billing/plan-page'

export const Route = createFileRoute('/_authenticated/settings/billing')({
  // Only the school owner (brief: the owner pays SchoolMS).
  beforeLoad: async ({ context }) => {
    const me = await context.queryClient.ensureQueryData(sessionQuery)
    if (!me?.access?.is_owner) throw notFound()
  },
  component: PlanAndBilling,
})
