import { createFileRoute } from '@tanstack/react-router'
import { FeesPage } from '@/modules/portal/pages'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/portal/fees/$id')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'portal', 'portal.view'),
  component: FeesPage,
})
