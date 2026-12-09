import { createFileRoute } from '@tanstack/react-router'
import { FinancePage } from '@/modules/finance'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/finance/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'finance', 'finance.view'),
  component: FinancePage,
})
