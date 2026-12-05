import { createFileRoute } from '@tanstack/react-router'
import { requirePlatform } from '@/lib/route-guards'
import { AdminFeedback } from '@/features/admin/tools'

export const Route = createFileRoute('/admin/feedback')({
  beforeLoad: ({ context }) =>
    requirePlatform(context.queryClient, 'feedback.view'),
  component: AdminFeedback,
})
