import { createFileRoute } from '@tanstack/react-router'
import { guestOnly } from '@/lib/route-guards'
import { ForgotPassword } from '@/features/auth/forgot-password'

export const Route = createFileRoute('/(auth)/forgot-password')({
  beforeLoad: ({ context }) => guestOnly(context.queryClient),
  component: ForgotPassword,
})
