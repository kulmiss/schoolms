import { createFileRoute } from '@tanstack/react-router'
import { SchoolNotificationSettings } from '@/modules/notifications/school'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute(
  '/_authenticated/settings/school-notifications'
)({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'notifications', 'notifications.manage'),
  component: SchoolNotificationSettings,
})
