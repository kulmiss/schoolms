import { createFileRoute } from '@tanstack/react-router'
import { FeesPage } from '@/modules/fees'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/fees/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'fees', 'fees.view'),
  component: FeesPage,
})
