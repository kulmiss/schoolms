import { createFileRoute } from '@tanstack/react-router'
import { SettingsNotifications } from '@/modules/notifications/preferences'

export const Route = createFileRoute('/_authenticated/settings/notifications')({
  component: SettingsNotifications,
})
