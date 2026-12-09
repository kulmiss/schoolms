import { queryOptions, useQuery, useQueryClient } from '@tanstack/react-query'
import { get, NetworkError, post, setSchool } from './api'
import { runSyncs } from './background-sync'
import {
  clearStored,
  readStored,
  removeStored,
  writeStored,
} from './offline-store'
import { reloadTo } from './reload-to'
import type { Me, SchoolFormat } from './types'

const STORED_ME = 'session.me'

/**
 * Who is signed in on this browser (null for guests). Never errors for guests.
 * Without internet the last known sign-in is used, so a teacher can still take
 * attendance offline; it is removed at sign-out.
 */
export const sessionQuery = queryOptions({
  queryKey: ['session'],
  queryFn: async (): Promise<Me | null> => {
    let me: Me | null
    try {
      me = (await get<{ me: Me | null }>('/auth/session')).me
    } catch (error) {
      const stored =
        error instanceof NetworkError
          ? await readStored<Me>(STORED_ME).catch(() => undefined)
          : undefined
      if (!stored) throw error
      me = stored
    }
    // Set before any page asks for school data.
    setSchool(me?.current_school ?? null)
    // A sign-in that ended only forgets the sign-in: saves waiting to be sent stay
    // (they belong to that person and are sent when they sign in again).
    if (me) await writeStored(STORED_ME, me).catch(() => undefined)
    else await removeStored(STORED_ME).catch(() => undefined)
    return me
  },
  staleTime: 60_000,
  retry: false,
  // Must run without internet too (it then uses the last sign-in).
  networkMode: 'always',
})

export function useMe(): Me | null {
  return useQuery(sessionQuery).data ?? null
}

/** Used before a school is chosen: the browser's time zone and plain Gregorian dates. */
const BROWSER_FORMAT: SchoolFormat = {
  timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
  calendar: 'gregorian',
  date_format: 'DD/MM/YYYY',
  currency: 'USD',
  status: 'active',
  week_start: 1,
  weekend_days: [0, 6],
}

/** A device-store key that belongs to one person in one school. */
export function personalKey(me: Me, name: string): string {
  return `${me.user.id}:${me.current_school ?? '-'}:${name}`
}

/** How the chosen school shows dates and money. */
export function useSchoolFormat(): SchoolFormat {
  return useMe()?.school ?? BROWSER_FORMAT
}

/** Is a module (or "module.feature") ON in the chosen school? */
export function moduleOn(me: Me | null, key: string): boolean {
  return me?.modules.includes(key) ?? false
}

export function canDo(me: Me | null, permission: string): boolean {
  return (
    me?.access?.is_owner === true ||
    (me?.access?.permissions.includes(permission) ?? false)
  )
}

export function useCan(): (permission: string) => boolean {
  const me = useMe()
  return (permission) => canDo(me, permission)
}

export function useSessionActions() {
  const client = useQueryClient()

  const setMe = (me: Me | null) => {
    setSchool(me?.current_school ?? null)
    client.setQueryData(sessionQuery.queryKey, me)
  }

  return {
    setMe,
    chooseSchool: async (id: string) => {
      const me = await post<Me>('/auth/school', { school: id })
      client.removeQueries({ predicate: (q) => q.queryKey[0] !== 'session' })
      setMe(me)
    },
    signOut: async () => {
      // Send what waits on this device first; it is removed below.
      await runSyncs(client)
      const result = await post<{ view_as_ended?: boolean }>('/auth/logout')
      // Nothing of this person stays on the device (offline lists, waiting saves).
      await clearStored().catch(() => undefined)
      client.clear()
      // Signing out while viewing as someone only ends the view (D162).
      if (result.view_as_ended) {
        reloadTo('/admin')
        return
      }
      setMe(null)
    },
  }
}
