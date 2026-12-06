import { createFileRoute } from '@tanstack/react-router'
import { StudentProfilePage } from '@/modules/students/profile'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/students/$id')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'students', 'students.view'),
  component: StudentProfilePage,
})
