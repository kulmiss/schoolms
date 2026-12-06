import { createFileRoute } from '@tanstack/react-router'
import { requirePlatform } from '@/lib/route-guards'
import { AdminWhatsNew } from '@/features/admin/tools'

export const Route = createFileRoute('/admin/whats-new')({
  beforeLoad: ({ context }) =>
    requirePlatform(context.queryClient, 'posts.manage'),
  component: AdminWhatsNew,
})
