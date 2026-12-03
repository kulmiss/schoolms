import { createFileRoute } from '@tanstack/react-router'
import { ThreadPage } from '@/modules/messages/thread'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/messages/$id')({
  beforeLoad: ({ context }) => requireModule(context.queryClient, 'messages'),
  component: ThreadPage,
})
