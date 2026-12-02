import { createFileRoute } from '@tanstack/react-router'
import { AttendancePage } from '@/modules/attendance'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/attendance/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'attendance', 'attendance.view'),
  component: AttendancePage,
})
