import { createFileRoute } from '@tanstack/react-router'
import { TimetablePage } from '@/modules/timetable'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/timetable/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'timetable', 'timetable.view'),
  component: TimetablePage,
})
