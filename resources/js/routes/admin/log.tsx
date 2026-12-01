import { createFileRoute } from '@tanstack/react-router'
import { requirePlatform } from '@/lib/route-guards'
import { AdminLog } from '@/features/admin/log'

export const Route = createFileRoute('/admin/log')({
  beforeLoad: ({ context }) =>
    requirePlatform(context.queryClient, 'audit.view'),
  component: AdminLog,
})
