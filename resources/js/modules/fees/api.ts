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
  /** Money above what was owed ("0.00" = none) and the owner's decision on it. */
  advance: Amount
  advance_status: 'waiting' | 'approved' | 'refused' | null
  voided: { at: string; reason: string | null } | null
}

export type RefundStatus = 'waiting' | 'approved' | 'refused' | 'paid'

export interface RefundRow {
  id: string
  /** credit: from the credit book; advance: extra money the owner refused. */
  kind: 'credit' | 'advance'
  amount: Amount
  reason: string
  status: RefundStatus
  asked_on: string | null
  method: PayMethod | null
  reference: string | null
  paid_on: string | null
}

export interface WaitingStudent {
  id: string | null
  name: string
  number: string
}

export interface Waiting {
  /** Today in the school's time zone. */
  today: string
  advances: {
    id: string
    receipt_no: string
    amount: Amount
    paid_on: string
    student: WaitingStudent
  }[]
  refunds: (RefundRow & { student: WaitingStudent })[]
}

export interface FeeLockRule {
  on: boolean
  minimum: Amount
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
  /** Results are held because fees are overdue (fee lock). */
  locked: boolean
  /** Credit: what is in the book, and how much of it waits to be given back. */
  credit: { balance: Amount; reserved: Amount }
  refunds: RefundRow[]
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
      /** The cashier confirmed taking more than is owed (the owner decides on the rest). */
      extra: boolean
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
  waiting: () => get<Waiting>('/fees/waiting'),
  approveAdvance: (payment: string) =>
    post(`/fees/payments/${payment}/advance/approve`),
  refuseAdvance: (payment: string, reason: string) =>
    post<RefundRow>(`/fees/payments/${payment}/advance/refuse`, { reason }),
  askRefund: (student: string, body: { amount: Amount; reason: string }) =>
    post<RefundRow>(`/fees/students/${student}/refunds`, body),
  decideRefund: (id: string, approve: boolean) =>
    post<RefundRow>(`/fees/refunds/${id}/decide`, { approve }),
  refundPaid: (
    id: string,
    body: { method: PayMethod; reference: string | null; paid_on: string }
  ) => post<RefundRow>(`/fees/refunds/${id}/paid`, body),
  lock: () => get<FeeLockRule>('/fees/lock'),
  saveLock: (body: FeeLockRule) => put<FeeLockRule>('/fees/lock', body),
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
