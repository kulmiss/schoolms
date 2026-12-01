import { createFileRoute } from '@tanstack/react-router'
import { requirePlatform } from '@/lib/route-guards'
import { AdminSchools } from '@/features/admin/schools'

export const Route = createFileRoute('/admin/schools/')({
  beforeLoad: ({ context }) =>
    requirePlatform(context.queryClient, 'schools.view'),
  component: AdminSchools,
})
