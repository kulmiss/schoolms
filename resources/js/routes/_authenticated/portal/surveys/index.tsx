import { createFileRoute } from '@tanstack/react-router'
import { ParentSurveysPage } from '@/modules/surveys/parent'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/portal/surveys/')({
  beforeLoad: ({ context }) => requireModule(context.queryClient, 'surveys'),
  component: ParentSurveysPage,
})
