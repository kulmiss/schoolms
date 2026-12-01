import { createFileRoute } from '@tanstack/react-router'
import { requirePermission } from '@/lib/route-guards'
import { Branches } from '@/features/branches'

export const Route = createFileRoute('/_authenticated/branches/')({
  beforeLoad: ({ context }) =>
    requirePermission(context.queryClient, 'branches.manage'),
  component: Branches,
})
