import { createFileRoute } from '@tanstack/react-router'
import { HomeworkPortalPage } from '@/modules/homework/portal'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/portal/homework/$id')({
  beforeLoad: ({ context }) => requireModule(context.queryClient, 'homework'),
  component: HomeworkPortalPage,
})
