import { createFileRoute } from '@tanstack/react-router'
import { requirePermission } from '@/lib/route-guards'
import { Roles } from '@/features/roles'

export const Route = createFileRoute('/_authenticated/roles/')({
  beforeLoad: ({ context }) =>
    requirePermission(context.queryClient, 'roles.manage'),
  component: Roles,
})
