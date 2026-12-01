import { createFileRoute } from '@tanstack/react-router'
import { guestOnly } from '@/lib/route-guards'
import { PinSignIn } from '@/features/auth/pin'

export const Route = createFileRoute('/(auth)/pin')({
  beforeLoad: ({ context }) => guestOnly(context.queryClient),
  component: PinSignIn,
})
