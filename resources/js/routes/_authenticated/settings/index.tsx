import { createFileRoute } from '@tanstack/react-router'
import { SettingsSchool } from '@/features/settings/school'

export const Route = createFileRoute('/_authenticated/settings/')({
  component: SettingsSchool,
})
