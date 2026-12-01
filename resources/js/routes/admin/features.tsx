import { createFileRoute } from '@tanstack/react-router'
import { requirePlatform } from '@/lib/route-guards'
import { AdminFeatures } from '@/features/admin/features'

export const Route = createFileRoute('/admin/features')({
  beforeLoad: ({ context }) =>
    requirePlatform(context.queryClient, 'features.manage'),
  component: AdminFeatures,
})
