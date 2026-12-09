import { createFileRoute } from '@tanstack/react-router'
import { requirePermission } from '@/lib/route-guards'
import { Members } from '@/features/members'

export const Route = createFileRoute('/_authenticated/members/')({
  beforeLoad: ({ context }) =>
    requirePermission(context.queryClient, 'members.view'),
  component: Members,
})
