import { createFileRoute } from '@tanstack/react-router'
import { guestOnly } from '@/lib/route-guards'
import { TwoFactor } from '@/features/auth/two-factor'

export const Route = createFileRoute('/(auth)/two-factor')({
  beforeLoad: ({ context }) => guestOnly(context.queryClient),
  component: TwoFactor,
})
