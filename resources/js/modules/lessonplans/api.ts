import { del, get, post, put } from '@/lib/api'

export type PlanStatus = 'draft' | 'submitted' | 'approved' | 'returned'

export interface Plan {
  id: string
  section: string | null
  section_id: string | null
  subject: string | null
  subject_id: string | null
  week_of: string
  topic: string
  objectives: string | null
  activities: string | null
  resources: string | null
  assessment: string | null
  status: PlanStatus
  review_note: string | null
  reviewed_by: string | null
  by: string | null
  own: boolean
}

export interface PlanInput {
  section: string
  subject: string
  week_of: string
  topic: string
  objectives: string
  activities: string
  resources: string
  assessment: string
}

export const plansApi = {
  options: () =>
    get<{
      approval: boolean
      reviews: boolean
      this_week: string
      sections: {
        id: string
        name: string
        subjects: { id: string; name: string }[]
      }[]
    }>('/lesson-plans/options'),
  list: (all: boolean, status: PlanStatus | 'all') =>
    get<{ more: boolean; data: Plan[] }>(
      `/lesson-plans?all=${all ? 1 : 0}${status === 'all' ? '' : `&status=${status}`}`
    ),
  add: (p: PlanInput) => post<Plan>('/lesson-plans', p),
  save: (id: string, p: PlanInput) => put<Plan>(`/lesson-plans/${id}`, p),
  submit: (id: string) => post<{ ok: boolean }>(`/lesson-plans/${id}/submit`),
  review: (id: string, approve: boolean, note: string) =>
    post<{ ok: boolean }>(`/lesson-plans/${id}/review`, { approve, note }),
  remove: (id: string) => del<{ ok: boolean }>(`/lesson-plans/${id}`),
  saveSettings: (approval: boolean) =>
    put<{ approval: boolean }>('/lesson-plans/settings', { approval }),
}
