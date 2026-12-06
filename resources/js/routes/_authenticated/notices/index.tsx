import { createFileRoute } from '@tanstack/react-router'
import { NoticesPage } from '@/modules/notices'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/notices/')({
  beforeLoad: ({ context }) => requireModule(context.queryClient, 'notices'),
  component: NoticesPage,
})
