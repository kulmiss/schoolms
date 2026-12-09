import { createFileRoute } from '@tanstack/react-router'
import { AdminSecurity } from '@/features/admin/account-pages'

export const Route = createFileRoute('/admin/security')({
  component: AdminSecurity,
})
