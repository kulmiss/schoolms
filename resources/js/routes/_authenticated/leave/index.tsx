import { createFileRoute } from '@tanstack/react-router'
import { LeavePage } from '@/modules/leave'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/leave/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'leave', 'leave.request'),
  component: LeavePage,
})
