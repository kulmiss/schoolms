import { createFileRoute } from '@tanstack/react-router'
import { requirePlatform } from '@/lib/route-guards'
import { AdminClosures } from '@/features/admin/tools'

export const Route = createFileRoute('/admin/closures')({
  beforeLoad: ({ context }) =>
    requirePlatform(context.queryClient, 'schools.status'),
  component: AdminClosures,
})
