import { createFileRoute } from '@tanstack/react-router'
import { requirePermission } from '@/lib/route-guards'
import { SettingsSchoolSecurity } from '@/features/settings/school-security'

export const Route = createFileRoute(
  '/_authenticated/settings/school-security'
)({
  beforeLoad: ({ context }) =>
    requirePermission(context.queryClient, 'school.settings.manage'),
  component: SettingsSchoolSecurity,
})
