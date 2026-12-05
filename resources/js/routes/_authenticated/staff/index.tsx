import { createFileRoute } from '@tanstack/react-router'
import { StaffPage } from '@/modules/staff/list'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/staff/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'staff', 'staff.view'),
  component: StaffPage,
})
