export type PlatformRole = 'owner' | 'support' | 'billing'

export type DateFormat =
  'DD/MM/YYYY' | 'MM/DD/YYYY' | 'YYYY-MM-DD' | 'DD.MM.YYYY'

/** How the chosen school shows dates and money. */
export interface SchoolFormat {
  timezone: string
  calendar: 'gregorian' | 'ethiopian'
  date_format: DateFormat
  currency: string
  status: 'active' | 'read_only' | 'suspended' | 'closed'
  /** 0 = Sunday ... 6 = Saturday. */
  week_start: number
  weekend_days: number[]
}

export interface ModuleMenuItem {
  key: string
  module: string
  label: string
  path: string
  icon: string
  group: string
}

export interface Me {
  user: {
    id: string
    name: string
    email: string | null
    phone: string | null
    username: string | null
    locale: string | null
    two_factor_enabled: boolean
    is_platform_staff: boolean
    platform_role: PlatformRole | null
  }
  schools: { id: string; name: string; code: string }[]
  current_school: string | null
  school: SchoolFormat | null
  /** Modules and features that are ON in this school. */
  modules: string[]
  /** Menu items of ON modules that this person may open. */
  menu: ModuleMenuItem[]
  /** "What's new" posts not seen yet. */
  whats_new?: number
  /** Maintenance (D171): nothing can be changed until the end time. */
  maintenance?: { message: string; until: string | null } | null
  /** Set while the platform owner views the app as this person (D162). */
  view_as?: { name: string; school: string; ends_at: string } | null
  live_demo?: { signup_url: string | null } | null
  support?: { whatsapp: string; email: string }
  /** Plan end, for the school owner only (null for others, or no end date). */
  billing?: {
    ends_on: string | null
    days_left: number | null
    grace_days: number
    read_only: boolean
  } | null
  access: {
    is_owner: boolean
    roles: string[]
    permissions: string[]
    fields: Record<string, 'hidden' | 'view' | 'edit'>
  } | null
}

export interface LoginResult extends Partial<Me> {
  two_factor: boolean
}
