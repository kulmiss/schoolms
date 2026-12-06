import { downloadFile, get, post, put, del, upload } from '@/lib/api'

/** Amounts are plain decimal text ("1250.50"); the server keeps whole minor units. */
export type Amount = string
export type Kind = 'expense' | 'income'
export type Method = 'cash' | 'bank' | 'mobile'

export interface Category {
  id: string
  kind: Kind
  name: string
}

export interface Entry {
  id: string
  kind: Kind
  category: { id: string | null; name: string }
  amount: Amount
  happened_on: string
  method: Method
  reference: string | null
  party: string | null
  note: string | null
  has_bill: boolean
  voided: { at: string; reason: string | null } | null
}

export interface EntryList {
  currency: string
  today: string
  categories: Category[]
  count: number
  page: number
  per_page: number
  /** Not void entries matching the filters. */
  totals: { income: Amount; expense: Amount }
  data: Entry[]
}

export interface EntryFilters {
  kind?: Kind
  from?: string
  to?: string
  page?: number
}

export interface ReportLine {
  months: Amount[]
  total: Amount
}

export interface FinanceReport {
  from: string
  to: string
  /** "YYYY-MM" */
  months: string[]
  /** Money from modules, e.g. fees; label is a text key. */
  sources: (ReportLine & { key: string; label: string })[]
  income: (ReportLine & { name: string })[]
  expenses: (ReportLine & { name: string })[]
  totals: {
    income: Amount[]
    expenses: Amount[]
    net: Amount[]
    income_total: Amount
    expenses_total: Amount
    net_total: Amount
  }
}

function query(params: Record<string, string | number | undefined>): string {
  const q = new URLSearchParams()
  for (const [k, v] of Object.entries(params))
    if (v !== undefined && v !== '') q.set(k, String(v))
  const text = q.toString()
  return text === '' ? '' : `?${text}`
}

export const financeApi = {
  entries: (f: EntryFilters) =>
    get<EntryList>(`/finance/entries${query({ ...f })}`),
  record: (form: FormData) => upload<Entry>('/finance/entries', form),
  void: (id: string, reason: string) =>
    post<Entry>(`/finance/entries/${id}/void`, { reason }),
  bill: (id: string, name: string) =>
    downloadFile(`/finance/entries/${id}/bill`, name),
  addCategory: (kind: Kind, name: string) =>
    post<Category>('/finance/categories', { kind, name }),
  renameCategory: (id: string, name: string) =>
    put<Category>(`/finance/categories/${id}`, { name }),
  deleteCategory: (id: string) => del(`/finance/categories/${id}`),
  report: (from?: string, to?: string) =>
    get<FinanceReport>(`/finance/report${query({ from, to })}`),
  reportCsv: (from: string, to: string) =>
    downloadFile(
      `/finance/report.csv${query({ from, to })}`,
      `income-vs-expenses-${from}-${to}.csv`
    ),
}
