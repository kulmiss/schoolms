import { type Me, type PlatformRole } from './types'

/** Mirrors App\Platform\PlatformRole::abilities(). The server checks again. */
const ABILITIES: Record<PlatformRole, string[]> = {
  owner: [
    'overview',
    'schools.view',
    'schools.plan',
    'schools.status',
    'schools.credits',
    'billing.manage',
    'plans.manage',
    'features.manage',
    'audit.view',
    'staff.manage',
    'view_as',
    'maintenance.manage',
    'posts.manage',
    'feedback.view',
  ],
  support: ['overview', 'schools.view', 'feedback.view'],
  billing: [
    'overview',
    'schools.view',
    'schools.plan',
    'schools.credits',
    'billing.manage',
  ],
}

export function platformCan(me: Me | null, ability: string): boolean {
  const role = me?.user.platform_role
  return role ? ABILITIES[role].includes(ability) : false
}
