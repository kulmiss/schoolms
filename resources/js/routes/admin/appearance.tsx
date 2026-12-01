import { createFileRoute } from '@tanstack/react-router'
import { AdminAppearance } from '@/features/admin/account-pages'

export const Route = createFileRoute('/admin/appearance')({
  component: AdminAppearance,
})
