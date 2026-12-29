import { createFileRoute } from '@tanstack/react-router'
import { SurveysPage } from '@/modules/surveys'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/surveys/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'surveys', 'surveys.manage'),
  component: SurveysPage,
})
