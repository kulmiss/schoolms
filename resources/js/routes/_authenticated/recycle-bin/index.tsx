import { createFileRoute } from '@tanstack/react-router'
import { requirePermission } from '@/lib/route-guards'
import { RecycleBin } from '@/features/recycle-bin'

export const Route = createFileRoute('/_authenticated/recycle-bin/')({
  beforeLoad: ({ context }) =>
    requirePermission(context.queryClient, 'recycle.view'),
  component: RecycleBin,
})
