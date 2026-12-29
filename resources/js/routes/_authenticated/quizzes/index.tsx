import { createFileRoute } from '@tanstack/react-router'
import { QuizzesPage } from '@/modules/quizzes'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/quizzes/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'quizzes', 'quizzes.create'),
  component: QuizzesPage,
})
