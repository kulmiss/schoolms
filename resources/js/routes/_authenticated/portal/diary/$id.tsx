import { createFileRoute } from '@tanstack/react-router'
import { DiaryPortalPage } from '@/modules/diary/portal'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/portal/diary/$id')({
  beforeLoad: ({ context }) => requireModule(context.queryClient, 'diary'),
  component: DiaryPortalPage,
})
