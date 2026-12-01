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
  settings: Record<string, unknown>
}

export function useSchool() {
  const client = useQueryClient()
  const query = useQuery({
    queryKey: ['school'],
    queryFn: () => get<SchoolData>('/school'),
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
