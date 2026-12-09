import { createFileRoute } from '@tanstack/react-router'
import { SignUp } from '@/features/auth/sign-up'

// Open to guests AND signed-in people (a teacher may start their own school).
export const Route = createFileRoute('/(auth)/sign-up')({
  component: SignUp,
})
