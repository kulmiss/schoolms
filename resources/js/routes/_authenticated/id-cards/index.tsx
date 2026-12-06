import { createFileRoute } from '@tanstack/react-router'
import { IdCardsPage } from '@/modules/idcards'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/id-cards/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'idcards', 'idcards.print'),
  component: IdCardsPage,
})
