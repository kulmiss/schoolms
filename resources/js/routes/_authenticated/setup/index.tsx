import { createFileRoute } from '@tanstack/react-router'
import { requirePermission } from '@/lib/route-guards'
import { SetupPage } from '@/features/setup'

export const Route = createFileRoute('/_authenticated/setup/')({
  beforeLoad: ({ context }) =>
    requirePermission(context.queryClient, 'school.settings.manage'),
  component: SetupPage,
})
