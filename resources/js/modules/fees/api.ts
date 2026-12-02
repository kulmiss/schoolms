import { del, get, getBlob, patch, post, put } from '@/lib/api'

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
  late_fee: boolean
}

export type PayMethod = 'cash' | 'bank' | 'mobile'

export interface PaymentRow {
  id: string
  receipt_no: string
  amount: Amount
  method: PayMethod
  reference: string | null
  paid_on: string
  voided: { at: string; reason: string | null } | null
}

export interface DiscountRow {
  id: string
  name: string
  kind: 'percent' | 'fixed'
  /** "12.5" (percent) or an amount */
  value: string
  types: { id: string; name: string }[]
  year: string | null
  reason: string
  ended: { at: string; reason: string | null } | null
}

export interface FeeRules {
  sibling: { second: string; third: string; fourth: string; types: string[] }
  late_fee: {
    kind: 'off' | 'fixed' | 'percent'
    value: string | null
    grace_days: number
  }
}

export interface Account {
  discounts: DiscountRow[]
  currency: string
  /** Today in the school's time zone. */
  today: string
  payments: PaymentRow[]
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
  pay: (
    student: string,
    body: {
      amount: Amount
      method: PayMethod
      reference: string | null
      paid_on: string
      note: string | null
      split: { charge: string; amount: Amount }[] | null
    }
  ) =>
    post<PaymentRow & { balance_after: Amount }>(
      `/fees/students/${student}/payments`,
      body
    ),
  voidPayment: (id: string, reason: string) =>
    post<PaymentRow>(`/fees/payments/${id}/void`, { reason }),
  receiptPath: (id: string, paper: 'A4' | 'Letter' | 'R80') =>
    `/fees/payments/${id}/receipt?paper=${paper}`,
  rules: () => get<FeeRules>('/fees/rules'),
  siblingRule: (body: {
    second: string
    third: string
    fourth: string
    types: string[]
  }) => put<FeeRules>('/fees/rules/sibling', body),
  lateFeeRule: (body: {
    kind: FeeRules['late_fee']['kind']
    value: string | null
    grace_days: number
  }) => put<FeeRules>('/fees/rules/late-fee', body),
  applyLateFees: () => post<{ added: number }>('/fees/late-fees/apply'),
  giveDiscount: (
    student: string,
    body: {
      year: string
      name: string
      kind: 'percent' | 'fixed'
      value: string
      types: string[]
      reason: string
    }
  ) => post<DiscountRow>(`/fees/students/${student}/discounts`, body),
  endDiscount: (id: string, reason: string) =>
    post<DiscountRow>(`/fees/discounts/${id}/end`, { reason }),
  waive: (id: string, reason: string) =>
    post(`/fees/charges/${id}/waive`, { reason }),
  cancelCharge: (id: string, reason: string) =>
    post<Account>(`/fees/charges/${id}/cancel`, { reason }),
}

/** Opens a PDF in a new tab (read with the session, never a public link). */
export async function openPdf(path: string): Promise<void> {
  const tab = window.open('', '_blank')
  try {
    const blob = await getBlob(path)
    const url = URL.createObjectURL(blob)
    if (tab) tab.location.href = url
    else window.location.href = url
    setTimeout(() => URL.revokeObjectURL(url), 60_000)
  } catch (e) {
    tab?.close()
    throw e
  }
}
