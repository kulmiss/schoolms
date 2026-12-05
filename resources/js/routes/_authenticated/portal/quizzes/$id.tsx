import { createFileRoute } from '@tanstack/react-router'
import { QuizzesPortalPage } from '@/modules/quizzes/portal'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/portal/quizzes/$id')({
  beforeLoad: ({ context }) => requireModule(context.queryClient, 'quizzes'),
  component: QuizzesPortalPage,
})
