import { createFileRoute } from '@tanstack/react-router'
import { requirePermission } from '@/lib/route-guards'
import { SettingsLevels } from '@/features/settings/levels'

export const Route = createFileRoute('/_authenticated/settings/levels')({
  beforeLoad: ({ context }) =>
    requirePermission(context.queryClient, 'school.settings.manage'),
  component: SettingsLevels,
})
