import { del, get, getBlob, post, put } from '@/lib/api'

export type ItemKind = 'allowance' | 'deduction'
export type ItemMethod = 'fixed' | 'basic' | 'gross'

export interface PayItem {
  id: string
  name: string
  kind: ItemKind
  method: ItemMethod
  value: string
  cap: string | null
  for_everyone: boolean
  active: boolean
}

export interface StaffRow {
  id: string
  name: string
  job_title: string | null
  basic: string | null
  on_payroll: boolean
  items: { item: string; excluded: boolean; value: string | null }[]
}

export interface RunSummary {
  id: string
  year: number
  month: number
  name: string
  period_from: string
  period_to: string
  working_days: number
  status: 'draft' | 'approved'
  people: number
  gross: string
  deductions: string
  net: string
  approved_at: string | null
}

export interface Slip {
  id: string
  name: string
  job_title: string | null
  basic: string
  leave_days: number
  extra_days: number
  missing_checkins: number
  absence_cut: string
  lines: { name: string; kind: ItemKind; amount: string }[]
  gross: string
  deductions: string
  net: string
  month?: string
}

export const payrollApi = {
  items: () => get<{ currency: string; data: PayItem[] }>('/payroll/items'),
  addItem: (i: Omit<PayItem, 'id' | 'active'>) =>
    post<PayItem>('/payroll/items', i),
  saveItem: (id: string, i: Omit<PayItem, 'id'>) =>
    put<PayItem>(`/payroll/items/${id}`, i),
  staff: () => get<{ currency: string; data: StaffRow[] }>('/payroll/staff'),
  savePerson: (
    id: string,
    p: Omit<StaffRow, 'id' | 'name' | 'job_title' | 'basic'> & { basic: string }
  ) => put<{ ok: boolean }>(`/payroll/staff/${id}`, p),
  runs: () =>
    get<{
      currency: string
      calendar: 'gregorian' | 'ethiopian'
      this_month: { year: number; month: number }
      data: RunSummary[]
    }>('/payroll/runs'),
  open: (year: number, month: number) =>
    post<{ id: string }>('/payroll/runs', { year, month }),
  run: (id: string) =>
    get<RunSummary & { slips: Slip[] }>(`/payroll/runs/${id}`),
  refresh: (id: string) =>
    post<RunSummary & { slips: Slip[] }>(`/payroll/runs/${id}/refresh`),
  approve: (id: string) => post<{ ok: boolean }>(`/payroll/runs/${id}/approve`),
  remove: (id: string) => del<{ ok: boolean }>(`/payroll/runs/${id}`),
  extraDays: (slip: string, days: number) =>
    put<{ ok: boolean }>(`/payroll/payslips/${slip}`, { extra_days: days }),
  mine: () => get<{ currency: string; data: Slip[] }>('/payroll/mine'),
  pdfPath: (slip: string) => `/payroll/payslips/${slip}/pdf`,
}

/** Opens a PDF in a new tab (read with the session, never a public link). */
export async function openPdf(path: string): Promise<void> {
  const tab = window.open('', '_blank')
  try {
    const url = URL.createObjectURL(await getBlob(path))
    if (tab) tab.location.href = url
    else window.location.href = url
    setTimeout(() => URL.revokeObjectURL(url), 60_000)
  } catch (e) {
    tab?.close()
    throw e
  }
}
