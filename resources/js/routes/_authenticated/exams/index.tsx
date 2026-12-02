import { createFileRoute } from '@tanstack/react-router'
import { ExamsPage } from '@/modules/exams'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/exams/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'exams', 'exams.view'),
  component: ExamsPage,
})
