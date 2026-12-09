import { createFileRoute } from '@tanstack/react-router'
import { requirePermission } from '@/lib/route-guards'
import { ActivityLog } from '@/features/activity'

export const Route = createFileRoute('/_authenticated/activity/')({
  beforeLoad: ({ context }) =>
    requirePermission(context.queryClient, 'activity.view'),
  component: ActivityLog,
})
