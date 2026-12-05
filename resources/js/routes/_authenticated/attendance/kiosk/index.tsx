import { createFileRoute } from '@tanstack/react-router'
import { KioskPage } from '@/modules/attendance/kiosk'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/attendance/kiosk/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'attendance.qr', 'attendance.manage'),
  component: KioskPage,
})
