import { createFileRoute } from '@tanstack/react-router'
import { FraudPage } from '@/modules/fraud'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/fraud/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'fraud', 'fraud.view'),
  component: FraudPage,
})
