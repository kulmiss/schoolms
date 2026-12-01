import { createFileRoute } from '@tanstack/react-router'
import { InviteWithToken } from '@/features/auth/invite'

export const Route = createFileRoute('/(auth)/invite/$token')({
  component: InviteWithToken,
})
