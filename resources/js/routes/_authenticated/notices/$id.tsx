import { createFileRoute } from '@tanstack/react-router'
import { NoticePage } from '@/modules/notices/view'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/notices/$id')({
  beforeLoad: ({ context }) => requireModule(context.queryClient, 'notices'),
  component: NoticePage,
})
