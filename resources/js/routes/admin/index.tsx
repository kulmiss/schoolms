import { createFileRoute } from '@tanstack/react-router'
import { requirePlatform } from '@/lib/route-guards'
import { AdminOverview } from '@/features/admin/overview'

export const Route = createFileRoute('/admin/')({
  beforeLoad: ({ context }) => requirePlatform(context.queryClient, 'overview'),
  component: AdminOverview,
})
