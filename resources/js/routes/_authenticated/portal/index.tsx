import { createFileRoute } from '@tanstack/react-router'
import { PortalPage } from '@/modules/portal'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/portal/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'portal', 'portal.view'),
  component: PortalPage,
})
