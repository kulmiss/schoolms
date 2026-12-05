import { del, downloadFile, get, getBlob, patch, post, put } from '@/lib/api'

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

export interface ClosingRow {
  id: string
  cashier: string
  day: string
  receipts: number
  expected_cash: Amount
  counted_cash: Amount
  /** counted − expected: below 0 = short, above 0 = over. */
  difference: Amount
  bank: Amount
  mobile: Amount
  cash_out: Amount
  reason: string | null
  closed_at: string
  /** The day's money changed after closing (e.g. a receipt voided later). */
  changed_since: boolean
  reopened: { at: string; by: string; reason: string | null } | null
}

export interface CashierDay {
  day: string
  today: string
  totals: {
    receipts: number
    cash: Amount
    bank: Amount
    mobile: Amount
    cash_out: Amount
    expected_cash: Amount
  }
  receipts: {
    id: string
    receipt_no: string
    student: string
    method: PayMethod
    reference: string | null
    amount: Amount
    voided: boolean
  }[]
  cash_out: {
    id: string
    student: string
    method: PayMethod | null
    reference: string | null
    amount: Amount
  }[]
  closing: ClosingRow | null
}

export interface ClosingList {
  from: string
  to: string
  /** true = every cashier (people who may reopen a day); false = only one's own. */
  all: boolean
  closings: ClosingRow[]
  per_cashier: {
    cashier: string
    days: number
    expected_cash: Amount
    counted_cash: Amount
    difference: Amount
    bank: Amount
    mobile: Amount
  }[]
  not_closed: { cashier: string; day: string; receipts: number }[]
}

export interface DebtorFilters {
  class?: string
  section?: string
  overdue?: boolean
  minimum?: string
  page?: number
}

export interface DebtorRow {
  id: string
  name: string
  number: string
  status: string
  place: string
  owed: Amount
  overdue: Amount
  oldest_due: string | null
  /** Overdue by days late: 1–30, 31–60, 61–90, more than 90. */
  ages: [Amount, Amount, Amount, Amount]
}

export interface DebtorList {
  today: string
  count: number
  page: number
  per_page: number
  totals: {
    owed: Amount
    overdue: Amount
    ages: [Amount, Amount, Amount, Amount]
  }
  data: DebtorRow[]
}

export interface CollectionLine {
  students: number
  charged: Amount
  collected: Amount
  owed: Amount
  overdue: Amount
  /** Percent collected, one decimal ("66.7"); null when nothing was charged. */
  rate: string | null
}

export interface CollectionReport {
  year: { id: string; name: string }
  years: { id: string; name: string; current: boolean }[]
  /** name null = students with no class in that year. */
  classes: (CollectionLine & { name: string | null })[]
  totals: CollectionLine
}

export interface ReminderList {
  day: string
  /** Days from the due day: −7 = 7 days before, 0 = on it, 7 = 7 days late. */
  schedule: number[]
  data: {
    id: string
    name: string
    number: string
    place: string
    total: Amount
    items: {
      description: string
      due_on: string
      balance: Amount
      offset: number
    }[]
  }[]
}

function debtorQuery(f: DebtorFilters): string {
  const q = new URLSearchParams()
  if (f.class) q.set('class', f.class)
  if (f.section) q.set('section', f.section)
  if (f.overdue) q.set('overdue', '1')
  if (f.minimum) q.set('minimum', f.minimum)
  if (f.page && f.page > 1) q.set('page', String(f.page))
  return q.toString()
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
  cashierDay: (day: string) => get<CashierDay>(`/fees/closing?day=${day}`),
  closeDay: (body: { day: string; counted: Amount; reason: string | null }) =>
    post<ClosingRow>('/fees/closing', body),
  /** No dates: this month so far (school date). */
  closings: (from?: string, to?: string) =>
    get<ClosingList>(
      `/fees/closings${from && to ? `?from=${from}&to=${to}` : ''}`
    ),
  reopenDay: (id: string, reason: string) =>
    post<ClosingRow>(`/fees/closings/${id}/reopen`, { reason }),
  debtors: (f: DebtorFilters) =>
    get<DebtorList>(`/fees/debtors?${debtorQuery(f)}`),
  debtorsCsv: (f: DebtorFilters, name: string) =>
    downloadFile(`/fees/debtors.csv?${debtorQuery({ ...f, page: 1 })}`, name),
  collection: (year?: string) =>
    get<CollectionReport>(`/fees/collection${year ? `?year=${year}` : ''}`),
  reminders: (day: string) => get<ReminderList>(`/fees/reminders?day=${day}`),
  saveReminderDays: (days: number[]) =>
    put<{ schedule: number[] }>('/fees/reminders/schedule', { days }),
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
