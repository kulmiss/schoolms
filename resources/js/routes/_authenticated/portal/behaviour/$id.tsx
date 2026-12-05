import { createFileRoute } from '@tanstack/react-router'
import { BehaviourPortalPage } from '@/modules/behaviour/portal'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/portal/behaviour/$id')({
  beforeLoad: ({ context }) => requireModule(context.queryClient, 'behaviour'),
  component: BehaviourPortalPage,
})
