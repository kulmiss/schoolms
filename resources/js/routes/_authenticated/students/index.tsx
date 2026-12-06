import { createFileRoute } from '@tanstack/react-router'
import { StudentsPage } from '@/modules/students/list'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/students/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'students', 'students.view'),
  component: StudentsPage,
})
