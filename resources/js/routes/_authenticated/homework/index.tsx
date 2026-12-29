import { createFileRoute } from '@tanstack/react-router'
import { HomeworkPage } from '@/modules/homework'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/homework/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'homework', 'homework.post'),
  component: HomeworkPage,
})
