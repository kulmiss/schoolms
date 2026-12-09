import { createFileRoute } from '@tanstack/react-router'
import { MessagesPage } from '@/modules/messages'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/messages/')({
  beforeLoad: ({ context }) => requireModule(context.queryClient, 'messages'),
  component: MessagesPage,
})
