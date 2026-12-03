import { createFileRoute } from '@tanstack/react-router'
import { RequestsInbox } from '@/modules/portal/requests'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/portal/requests')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'portal', 'portal.requests'),
  component: RequestsInbox,
})
