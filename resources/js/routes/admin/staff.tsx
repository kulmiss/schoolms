import { createFileRoute } from '@tanstack/react-router'
import { requirePlatform } from '@/lib/route-guards'
import { AdminStaff } from '@/features/admin/staff'

export const Route = createFileRoute('/admin/staff')({
  beforeLoad: ({ context }) =>
    requirePlatform(context.queryClient, 'staff.manage'),
  component: AdminStaff,
})
