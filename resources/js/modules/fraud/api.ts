import { get, post, put } from '@/lib/api'

export type FraudKind =
  'mark_change' | 'deletions' | 'void_after_closing' | 'many_voids'

export interface FraudAlertRow {
  id: string
  kind: FraudKind
  who: string
  label: string | null
  details: Record<string, number | string>
  at: string
  seen: boolean
}

export interface FraudLimits {
  mark_points: number
  deletions_per_hour: number
  voids_per_day: number
}

export const fraudApi = {
  list: (page = 1) =>
    get<{
      unseen: number
      data: FraudAlertRow[]
      meta: { page: number; pages: number; total: number }
    }>(`/fraud/alerts?page=${page}`),
  seen: (id: string) => post<FraudAlertRow>(`/fraud/alerts/${id}/seen`),
  seenAll: () => post<{ seen: number }>('/fraud/alerts/seen'),
  limits: () => get<FraudLimits>('/fraud/settings'),
  saveLimits: (limits: FraudLimits) =>
    put<FraudLimits>('/fraud/settings', limits),
}
