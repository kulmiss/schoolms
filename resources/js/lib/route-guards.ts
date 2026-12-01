import { type QueryClient } from '@tanstack/react-query'
import { notFound, redirect } from '@tanstack/react-router'
import { platformCan } from '@/lib/platform'
import { canDo, moduleOn, sessionQuery } from '@/lib/session'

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

/** A Super Admin page that needs a platform ability: without it, it does not exist (404). */
export async function requirePlatform(
  queryClient: QueryClient,
  ability: string
) {
  const me = await queryClient.ensureQueryData(sessionQuery)
  if (!platformCan(me, ability)) throw notFound()
}

/** A page of a module: when the module is OFF or the right is missing, it does not exist (404). */
export async function requireModule(
  queryClient: QueryClient,
  module: string,
  permission?: string
) {
  const me = await queryClient.ensureQueryData(sessionQuery)
  if (!moduleOn(me, module) || (permission && !canDo(me, permission))) {
    throw notFound()
  }
}
