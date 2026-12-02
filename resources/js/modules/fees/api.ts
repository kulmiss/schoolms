import { del, get, patch, post, put } from '@/lib/api'

/** Amounts are plain decimal text ("1250.50"); the server keeps whole minor units. */
export type Amount = string

export interface FeeType {
  id: string
  name: string
  code: string
  sort: number
}

export interface Instalment {
  id: string | null
  name: string
  amount: Amount
  due_on: string
}

export interface Plan {
  id: string
  class: string
  type: string
  instalments: (Instalment & { id: string })[]
  total: Amount
}

export interface FeeSetup {
  currency: string
  year: {
    id: string
    name: string
    archived: boolean
    starts_on: string
    ends_on: string
  } | null
  years: { id: string; name: string; current: boolean }[]
  types: FeeType[]
  classes: { id: string; name: string; level: string }[]
  plans: Plan[]
}

export interface Charge {
  id: string
  year: string | null
  type: string
  description: string
  amount: Amount
  discount: Amount
  paid: Amount
  balance: Amount
  due_on: string
  moved: boolean
  overdue: boolean
  cancelled: { at: string; reason: string | null } | null
  by_hand: boolean
}

export interface Account {
  currency: string
  student: { id: string; name: string; number: string; status: string }
  totals: Record<
    'charged' | 'discount' | 'paid' | 'balance' | 'overdue',
    Amount
  >
  charges: Charge[]
}

export interface FoundStudent {
  id: string
  name: string
  number: string
  status: string
  balance: Amount
}

export const feesApi = {
  setup: (year?: string) =>
    get<FeeSetup>(`/fees/setup${year ? `?year=${year}` : ''}`),
  addType: (body: { name: string; code: string }) =>
    post<FeeType>('/fees/types', body),
  updateType: (id: string, body: { name: string; code: string }) =>
    put<FeeType>(`/fees/types/${id}`, body),
  removeType: (id: string) => del(`/fees/types/${id}`),
  savePlan: (body: {
    year: string
    class: string
    type: string
    instalments: Instalment[]
  }) => put<FeeSetup & { added: number; kept: number }>('/fees/plans', body),
  chargeYear: (year: string) =>
    post<{ added: number }>('/fees/charge-year', { year }),
  search: (q: string) =>
    get<{ data: FoundStudent[] }>(
      `/fees/students?${new URLSearchParams({ q }).toString()}`
    ),
  account: (student: string) => get<Account>(`/fees/students/${student}`),
  addCharge: (
    student: string,
    body: {
      year: string
      type: string
      description: string
      amount: Amount
      due_on: string
    }
  ) => post<Account>(`/fees/students/${student}/charges`, body),
  moveCharge: (id: string, dueOn: string) =>
    patch<Account>(`/fees/charges/${id}`, { due_on: dueOn }),
  cancelCharge: (id: string, reason: string) =>
    post<Account>(`/fees/charges/${id}/cancel`, { reason }),
}
