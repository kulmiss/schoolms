import { createFileRoute } from '@tanstack/react-router'
import { TodayPage } from '@/modules/attendance/today'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/today/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'attendance', 'attendance.take'),
  component: TodayPage,
})
