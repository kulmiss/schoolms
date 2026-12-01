import { z } from 'zod'
import { createFileRoute } from '@tanstack/react-router'
import { guestOnly } from '@/lib/route-guards'
import { SignIn } from '@/features/auth/sign-in'

export const Route = createFileRoute('/(auth)/sign-in')({
  validateSearch: z.object({
    redirect: z.string().startsWith('/').optional().catch(undefined),
    error: z.string().optional().catch(undefined),
  }),
  beforeLoad: ({ context }) => guestOnly(context.queryClient),
  component: SignIn,
})
