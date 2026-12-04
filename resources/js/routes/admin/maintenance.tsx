import { createFileRoute } from '@tanstack/react-router'
import { requirePlatform } from '@/lib/route-guards'
import { AdminMaintenance } from '@/features/admin/tools'

export const Route = createFileRoute('/admin/maintenance')({
  beforeLoad: ({ context }) =>
    requirePlatform(context.queryClient, 'maintenance.manage'),
  component: AdminMaintenance,
})
