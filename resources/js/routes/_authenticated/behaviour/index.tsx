import { createFileRoute } from '@tanstack/react-router'
import { BehaviourPage } from '@/modules/behaviour'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/behaviour/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'behaviour', 'behaviour.record'),
  component: BehaviourPage,
})
