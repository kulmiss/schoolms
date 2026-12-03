import { createFileRoute } from '@tanstack/react-router'
import { TimetablePage } from '@/modules/portal/pages'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/portal/timetable/$id')({
  beforeLoad: ({ context }) => requireModule(context.queryClient, 'portal'),
  component: TimetablePage,
})
