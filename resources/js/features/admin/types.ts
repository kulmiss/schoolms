export type SchoolStatus = 'active' | 'read_only' | 'suspended' | 'closed'

export interface AdminSchool {
  id: string
  name: string
  code: string
  country: string | null
  currency: string
  status: SchoolStatus
  is_demo: boolean
  plan: { key: string; name: string } | null
  owner: { name: string; email: string | null } | null
  created_at: string | null
  people?: number
}

export interface Overview {
  schools: number
  new_schools_30_days: number
  demo_schools: number
  active_people: number
  by_status: Record<SchoolStatus, number>
  by_plan: { key: string; name: string; schools: number }[]
}

/** null = no switch at this level (the default applies). */
export type Switch = boolean | null
