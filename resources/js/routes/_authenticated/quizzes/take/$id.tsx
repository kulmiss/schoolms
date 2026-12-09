import { createFileRoute } from '@tanstack/react-router'
import { TakePage } from '@/modules/quizzes/take'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/quizzes/take/$id')({
  beforeLoad: ({ context }) => requireModule(context.queryClient, 'quizzes'),
  component: TakePage,
})
