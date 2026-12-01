import { type QueryClient } from '@tanstack/react-query'
import { notFound, redirect } from '@tanstack/react-router'
import { canDo, sessionQuery } from '@/lib/session'

/** Pages for guests only (sign in etc.): signed-in people go home. */
export async function guestOnly(queryClient: QueryClient) {
  const me = await queryClient.ensureQueryData(sessionQuery)
  if (me) throw redirect({ to: '/' })
}

/** A page that needs a permission: without it, it does not exist (404). */
export async function requirePermission(
  queryClient: QueryClient,
  permission: string
) {
  const me = await queryClient.ensureQueryData(sessionQuery)
  if (!canDo(me, permission)) throw notFound()
}
