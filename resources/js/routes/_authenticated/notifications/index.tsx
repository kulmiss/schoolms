import { createFileRoute } from '@tanstack/react-router'
import { NotificationsPage } from '@/modules/notifications'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/notifications/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'notifications'),
  component: NotificationsPage,
})
