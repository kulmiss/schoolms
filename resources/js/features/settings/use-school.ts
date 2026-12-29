import { useQuery, useQueryClient } from '@tanstack/react-query'
import { get, patch } from '@/lib/api'

export interface SchoolData {
  id: string
  name: string
  code: string
  country: string
  currency: string
  timezone: string
  calendar: 'gregorian' | 'ethiopian'
  date_format: string
  week_start: number
  weekend_days: number[]
  setup_completed: boolean
  /** "#RRGGBB", or null for the default colour. */
  brand_color: string | null
  /** The school has a logo (read it from /school/logo). */
  logo: boolean
  settings: Record<string, unknown>
}

/** The school's details; `enabled: false` for people who may not see them (no request at all). */
export function useSchool(enabled = true) {
  const client = useQueryClient()
  const query = useQuery({
    queryKey: ['school'],
    queryFn: () => get<SchoolData>('/school'),
    enabled,
  })

  return {
    query,
    saveBasics: async (values: Partial<SchoolData>) =>
      client.setQueryData(
        ['school'],
        await patch<SchoolData>('/school', values)
      ),
    saveSettings: async (settings: Record<string, unknown>) =>
      client.setQueryData(
        ['school'],
        await patch<SchoolData>('/school/settings', { settings })
      ),
  }
}
