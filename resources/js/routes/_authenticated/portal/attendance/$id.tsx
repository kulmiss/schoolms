import { createFileRoute } from '@tanstack/react-router'
import { AttendancePage } from '@/modules/portal/pages'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/portal/attendance/$id')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'portal', 'portal.view'),
  component: AttendancePage,
})
