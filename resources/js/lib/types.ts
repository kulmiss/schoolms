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
