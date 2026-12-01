import { useArea } from '@/context/area-provider'
import { type NavGroup } from '../types'
import { useAdminNavGroups } from './use-admin-nav-groups'
import { useNavGroups } from './use-nav-groups'

/** The menu of the area that is open (school portal or Super Admin). */
export function useAreaNav(): NavGroup[] {
  const area = useArea()
  const school = useNavGroups()
  const admin = useAdminNavGroups()
  return area === 'admin' ? admin : school
}

/** Where "my account" pages live in the open area. */
export function useAccountLinks() {
  const area = useArea()
  const base = area === 'admin' ? '/admin' : '/settings'
  return {
    account: `${base}/account`,
    security: `${base}/security`,
    appearance: `${base}/appearance`,
  } as const
}
