import { get, post, put } from '@/lib/api'

export type LeaveStatus = 'pending' | 'approved' | 'refused' | 'cancelled'

export interface LeaveType {
  id: string
  name: string
  days_per_year: number | null
  paid: boolean
  active: boolean
}

export interface LeaveRow {
  id: string
  type: string | null
  paid: boolean | null
  starts_on: string
  ends_on: string
  days: number
  reason: string | null
  status: LeaveStatus
  decided_by: string | null
  decision_note: string | null
  own: boolean
  name?: string
  left?: number | null
}

export interface Mine {
  year: { id: string; name: string } | null
  years: { id: string; name: string }[]
  types: LeaveType[]
  balances: {
    type: string
    paid: boolean
    allowed: number | null
    taken: number
    waiting: number
    left: number | null
  }[]
  requests: LeaveRow[]
  can_approve: boolean
}

export const leaveApi = {
  mine: (year?: string) =>
    get<Mine>(`/leave/mine${year ? `?year=${year}` : ''}`),
  ask: (r: {
    type: string
    starts_on: string
    ends_on: string
    reason: string
  }) => post<{ id: string; days: number }>('/leave', r),
  cancel: (id: string) => post<{ ok: boolean }>(`/leave/${id}/cancel`),
  requests: (status: LeaveStatus | 'all', page = 1) =>
    get<{ more: boolean; data: LeaveRow[] }>(
      `/leave/requests?page=${page}${status === 'all' ? '' : `&status=${status}`}`
    ),
  decide: (id: string, approve: boolean, note: string) =>
    post<{ ok: boolean }>(`/leave/${id}/decide`, { approve, note }),
  types: () => get<{ data: LeaveType[] }>('/leave/types'),
  addType: (t: Omit<LeaveType, 'id' | 'active'>) =>
    post<LeaveType>('/leave/types', t),
  saveType: (id: string, t: Omit<LeaveType, 'id'>) =>
    put<LeaveType>(`/leave/types/${id}`, t),
}
