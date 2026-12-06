import { createFileRoute } from '@tanstack/react-router'
import { CalendarPage } from '@/modules/calendar'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/calendar/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'calendar', 'calendar.view'),
  component: CalendarPage,
})
