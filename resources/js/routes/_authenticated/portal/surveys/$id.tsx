import { createFileRoute } from '@tanstack/react-router'
import { AnswerPage } from '@/modules/surveys/parent'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/portal/surveys/$id')({
  beforeLoad: ({ context }) => requireModule(context.queryClient, 'surveys'),
  component: AnswerPage,
})
