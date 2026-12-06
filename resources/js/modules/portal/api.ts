import { downloadFile, get, post } from '@/lib/api'

export type Tone = 'good' | 'bad' | 'muted'

/** A card given by a module; the keys are text keys from that module's texts. */
export interface PortalCardData {
  key: string
  title: string
  lines: { label: string; value?: string; value_key?: string; tone?: Tone }[]
  link?: string | null
  note?: string | null
}

export interface Child {
  id: string
  name: string
  number: string
  place: string | null
}

export interface StudentWeekDay {
  weekday: number
  lessons: {
    period: string
    starts_at: string
    ends_at: string
    subject: string
    teacher: string | null
  }[]
}

export const portalApi = {
  me: () =>
    get<{ student: Child | null; cards: PortalCardData[] }>('/portal/me'),
  week: (id: string) =>
    get<{ days: StudentWeekDay[] }>(`/timetable/portal/${id}`),
  home: () => get<{ children: Child[]; cards: PortalCardData[] }>('/portal'),
  child: (id: string) =>
    get<{ id: string; cards: PortalCardData[] }>(`/portal/children/${id}`),
}

export interface ParentFees {
  currency: string
  name: string
  owed: string
  charges: {
    description: string
    due_on: string
    amount: string
    paid: string
    balance: string
    late: boolean
  }[]
  payments: {
    id: string
    receipt_no: string
    amount: string
    paid_on: string
    method: string
    voided: boolean
  }[]
}

export interface ParentExam {
  id: string
  name: string
  term: string | null
  average: number | null
  grade: string | null
  pass: boolean | null
  rank: number | null
  subjects: {
    name: string
    percent: number | null
    grade: string | null
    pass: boolean | null
  }[]
}

export interface ParentResults {
  held: boolean
  exams: ParentExam[]
  report_cards: { id: string; period: string; published_at: string | null }[]
}

export interface ParentAttendance {
  month: string
  totals: { present: number; absent: number; late: number; excused: number }
  days: { date: string; kind: string; name: string; color: string }[]
}

export const childApi = {
  fees: (id: string) => get<ParentFees>(`/fees/portal/${id}`),
  receipt: (id: string, payment: string, name: string) =>
    downloadFile(`/fees/portal/${id}/receipts/${payment}`, name),
  results: (id: string) => get<ParentResults>(`/exams/portal/${id}`),
  reportCard: (id: string, card: string, name: string) =>
    downloadFile(`/exams/portal/${id}/report-cards/${card}`, name),
  /** No month: the school's current month. */
  attendance: (id: string, month: string | null) =>
    get<ParentAttendance>(
      `/attendance/portal/${id}${month ? `?month=${month}` : ''}`
    ),
}

export interface ParentRequestRow {
  id: string
  kind: 'absence' | 'letter'
  status: 'waiting' | 'approved' | 'refused'
  student: { id: string | null; name: string }
  parent: string
  from: string | null
  to: string | null
  letter: string | null
  reason: string
  note: string | null
  asked_at: string
  decided_at: string | null
  has_letter: boolean
}

export interface AskRequest {
  student: string
  kind: 'absence' | 'letter'
  from: string | null
  to: string | null
  reason: string
  template: string | null
}

export const requestsApi = {
  options: () =>
    get<{ letters: { id: string; name: string }[] }>(
      '/portal/requests/options'
    ),
  mine: () => get<{ data: ParentRequestRow[] }>('/portal/requests/mine'),
  ask: (data: AskRequest) => post<ParentRequestRow>('/portal/requests', data),
  letter: (id: string, name: string) =>
    downloadFile(`/portal/requests/${id}/letter`, name),
  inbox: (all: boolean, page: number) =>
    get<{ more: boolean; data: ParentRequestRow[] }>(
      `/portal/requests?status=${all ? 'all' : 'waiting'}&page=${page}`
    ),
  decide: (id: string, approve: boolean, note: string) =>
    post<ParentRequestRow>(`/portal/requests/${id}/decide`, { approve, note }),
}
