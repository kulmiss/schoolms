import { createFileRoute } from '@tanstack/react-router'
import { StaffProfilePage } from '@/modules/staff/profile'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/staff/$id')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'staff', 'staff.view'),
  component: StaffProfilePage,
})
