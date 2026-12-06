import { createFileRoute } from '@tanstack/react-router'
import { requirePlatform } from '@/lib/route-guards'
import { AdminBilling } from '@/features/admin/billing'

export const Route = createFileRoute('/admin/billing')({
  beforeLoad: ({ context }) =>
    requirePlatform(context.queryClient, 'billing.manage'),
  component: AdminBilling,
})
