import { createFileRoute } from '@tanstack/react-router'
import { MePage } from '@/modules/portal/me'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/portal/me')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'portal', 'portal.self'),
  component: MePage,
})
