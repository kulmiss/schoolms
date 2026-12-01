import { queryOptions, useQuery, useQueryClient } from '@tanstack/react-query'
import { get, post, setSchool } from './api'
import type { Me, SchoolFormat } from './types'

/** Who is signed in on this browser (null for guests). Never errors for guests. */
export const sessionQuery = queryOptions({
  queryKey: ['session'],
  queryFn: async () => {
    const { me } = await get<{ me: Me | null }>('/auth/session')
    // Set before any page asks for school data.
    setSchool(me?.current_school ?? null)
    return me
  },
  staleTime: 60_000,
  retry: false,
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
      await post('/auth/logout')
      client.clear()
      setMe(null)
    },
  }
}
