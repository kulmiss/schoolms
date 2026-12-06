import { get, patch, post, put, del } from '@/lib/api'

export type Kind = 'present' | 'absent' | 'late' | 'excused'

export interface Status {
  id: string
  key: Kind | null
  name: string
  code: string
  color: string
  counts_as: Kind
  is_active: boolean
}

export interface SheetStudent {
  id: string
  name: string
  number: string | null
  photo: string | null
  mark: { status: string; note: string | null } | null
  /** The student's card (QR text), for scanning in class; null without QR. */
  qr: string | null
}

export interface Sheet {
  mode: 'daily' | 'period'
  date: string
  today: string
  closed: string | null
  holiday: string | null
  locked: string | null
  section: { id: string; label: string }
  lesson: {
    id: string
    subject: string | null
    period: string | null
    starts_at: string | null
    ends_at: string | null
  } | null
  taken: {
    version: number
    at: string
    changed_at: string
    /** Saved on a phone without internet on its day, received later (Q22). */
    sent_late: string | null
    counts: Record<Kind, number>
  } | null
  /** Shown from the copy on this phone (no internet). */
  offline?: boolean
  statuses: Status[]
  students: SheetStudent[]
}

export interface SheetQuery {
  section: string
  date: string
  lesson?: string
}

export interface Mark {
  student: string
  status: string
  note?: string | null
}

function query(q: SheetQuery): string {
  const params = new URLSearchParams({ section: q.section, date: q.date })
  if (q.lesson) params.set('lesson', q.lesson)
  return params.toString()
}

export const attendanceApi = {
  sections: () =>
    get<{
      mode: 'daily' | 'period'
      today: string
      data: { id: string; label: string }[]
    }>('/attendance/sections'),
  sheet: (q: SheetQuery) => get<Sheet>(`/attendance/sheet?${query(q)}`),
  /** `savedAt`: when the phone kept the list offline (it may then arrive after its day). */
  save: (
    q: SheetQuery,
    marks: Mark[],
    clientId: string,
    baseVersion: number,
    savedAt?: string
  ) =>
    put<Sheet>('/attendance/sheet', {
      ...q,
      marks,
      client_id: clientId,
      base_version: baseVersion,
      ...(savedAt ? { saved_at: savedAt } : {}),
    }),
  statuses: () =>
    get<{
      mode: 'daily' | 'period'
      settings: AttendanceSettings
      data: Status[]
    }>('/attendance/statuses'),
  addStatus: (body: Omit<Status, 'id' | 'key' | 'is_active'>) =>
    post<Status>('/attendance/statuses', body),
  updateStatus: (id: string, body: Partial<Omit<Status, 'id' | 'key'>>) =>
    patch<Status>(`/attendance/statuses/${id}`, body),
  deleteStatus: (id: string) => del(`/attendance/statuses/${id}`),
  updateSettings: (body: Partial<AttendanceSettings>) =>
    put<AttendanceSettings>('/attendance/settings', body),
  studentCards: (section: string) =>
    get<{ section: { id: string; label: string }; data: Card[] }>(
      `/attendance/cards?section=${section}`
    ),
  staffCards: () => get<{ data: Card[] }>('/attendance/cards/staff'),
  renewCard: (type: 'student' | 'staff', id: string) =>
    post<{ qr: string }>('/attendance/cards/renew', { type, id }),
  scan: (code: string, scannedAt: string) =>
    post<ScanResult>('/attendance/scan', { code, scanned_at: scannedAt }),
  myCheckIn: () =>
    get<{ self_allowed: boolean; today: CheckIn | null }>(
      '/attendance/staff/me'
    ),
  checkIn: (action: 'in' | 'out') =>
    post<{ result: string; today: CheckIn | null }>('/attendance/staff/me', {
      action,
    }),
  month: (section: string, from: string, to: string) =>
    get<MonthReport>(
      `/attendance/month?section=${section}&from=${from}&to=${to}`
    ),
  monthCsvPath: (section: string, from: string, to: string) =>
    `/attendance/month.csv?section=${section}&from=${from}&to=${to}`,
  student: (id: string, year?: string) =>
    get<StudentReport>(
      `/attendance/students/${id}${year ? `?year=${year}` : ''}`
    ),
  day: (date?: string) =>
    get<{
      date: string
      mode: 'daily' | 'period'
      open: boolean
      data: DayRow[]
    }>(`/attendance/day${date ? `?date=${date}` : ''}`),
  staffDay: (date?: string) =>
    get<{ date: string; open: boolean; data: StaffDayRow[] }>(
      `/attendance/staff${date ? `?date=${date}` : ''}`
    ),
}

export interface Totals {
  present: number
  absent: number
  late: number
  excused: number
  days: number
  /** % of counted days present or late (excused days are not counted); null = no days. */
  rate: number | null
}

export type Cell = { kind: Kind; code: string; color: string } | 'out' | null

export interface MonthReport {
  section: { id: string; label: string }
  from: string
  to: string
  days: string[]
  students: {
    id: string
    name: string
    number: string | null
    cells: Record<string, Cell>
    totals: Totals
  }[]
  day_totals: Record<string, Record<Kind, number>>
}

export interface StudentReport {
  years: { id: string; name: string }[]
  report: {
    year: { id: string; name: string }
    totals: Totals
    terms: { name: string; totals: Totals }[]
    days: {
      date: string
      kind: Kind
      name: string
      code: string
      color: string
      note: string | null
    }[]
  } | null
}

export interface DayRow {
  section: { id: string; label: string }
  class_teacher: string | null
  open: boolean
  taken: boolean | null
  counts: Record<Kind, number> | null
  lessons: { planned: number; taken: number } | null
}

export interface AttendanceSettings {
  mode: 'daily' | 'period'
  late_after: string | null
  staff_self: boolean
}

export interface Card {
  id: string
  name: string | null
  number?: string | null
  qr: string
}

export interface ScanResult {
  kind: 'student' | 'staff'
  name: string | null
  label: string | null
  result:
    | 'present'
    | 'late'
    | 'absent'
    | 'excused'
    | 'already'
    | 'in'
    | 'out'
    | 'already_in'
    | 'already_out'
  status: string | null
  time: string
}

export interface CheckIn {
  in: string
  out: string | null
  method: string
}

export interface StaffDayRow {
  id: string
  name: string | null
  in: string | null
  out: string | null
  method: string | null
}

/** Button colours of a mark (selected), readable in light and dark mode. */
export const STATUS_COLORS: Record<string, string> = {
  green: 'bg-emerald-600 text-white hover:bg-emerald-600/90',
  red: 'bg-red-600 text-white hover:bg-red-600/90',
  amber: 'bg-amber-400 text-black hover:bg-amber-400/90',
  blue: 'bg-blue-600 text-white hover:bg-blue-600/90',
  gray: 'bg-slate-600 text-white hover:bg-slate-600/90',
  purple: 'bg-violet-600 text-white hover:bg-violet-600/90',
}
