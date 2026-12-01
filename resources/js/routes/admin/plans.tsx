import { createFileRoute } from '@tanstack/react-router'
import { requirePlatform } from '@/lib/route-guards'
import { AdminPlans } from '@/features/admin/plans'

export const Route = createFileRoute('/admin/plans')({
  beforeLoad: ({ context }) =>
    requirePlatform(context.queryClient, 'plans.manage'),
  component: AdminPlans,
})
