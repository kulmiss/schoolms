import { createFileRoute } from '@tanstack/react-router'
import { AcademicPage } from '@/modules/academic'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/academic/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'academic', 'academic.view'),
  component: AcademicPage,
})
