import { createFileRoute } from '@tanstack/react-router'
import { requirePlatform } from '@/lib/route-guards'
import { AdminSchoolDetail } from '@/features/admin/school-detail'

export const Route = createFileRoute('/admin/schools/$id')({
  beforeLoad: ({ context }) =>
    requirePlatform(context.queryClient, 'schools.view'),
  component: AdminSchoolDetail,
})
