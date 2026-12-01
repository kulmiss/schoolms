import { createFileRoute, redirect } from '@tanstack/react-router'
import { sessionQuery } from '@/lib/session'
import { ChooseSchool } from '@/features/auth/choose-school'

export const Route = createFileRoute('/(auth)/choose-school')({
  beforeLoad: async ({ context }) => {
    const me = await context.queryClient.ensureQueryData(sessionQuery)
    if (!me) throw redirect({ to: '/sign-in' })
  },
  component: ChooseSchool,
})
