import { formatMoney, parseMoney } from '@/lib/money'

/** Our invoices to schools are always in US dollars (Q14), kept in cents. */
export const USD = 'USD'

export type Period = 'monthly' | 'term' | 'yearly'
export const PERIODS: Period[] = ['monthly', 'term', 'yearly']

export type InvoiceStatus = 'unpaid' | 'paid' | 'void'

export interface Invoice {
  id: string
  number: string
  plan: string
  period: Period
  starts_on: string
  ends_on: string
  issued_on: string
  due_on: string
  total: number
  total_text: string
  status: InvoiceStatus
  paid_on: string | null
  receipt_number: string | null
  void_reason: string | null
}

export interface UsageRow {
  key: 'students' | 'branches' | 'staff' | 'storage_mb'
  used: number
  limit: number | null
}

/** 2500 → "25.00" (exact: whole cents, no floats). Amounts here are never below 0. */
export function centsToText(cents: number): string {
  return `${Math.floor(cents / 100)}.${String(cents % 100).padStart(2, '0')}`
}

/** 2500 → "$25.00" in the person's language. */
export function usd(cents: number): string {
  return formatMoney(centsToText(cents), USD)
}

/** "25.5" → 2550; null when it is not a plain amount of dollars and cents. */
export function textToCents(text: string): number | null {
  const plain = parseMoney(text, USD)
  if (plain === null) return null
  const [whole = '0', fraction = '00'] = plain.split('.')
  const cents = Number(whole) * 100 + Number(fraction)
  return Number.isSafeInteger(cents) ? cents : null
}

/** 1500 → "15", 1250 → "12.5" (hundredths of a percent, as the server keeps tax). */
export function rateToText(hundredths: number): string {
  const whole = Math.trunc(hundredths / 100)
  const rest = String(hundredths % 100)
    .padStart(2, '0')
    .replace(/0+$/, '')
  return rest === '' ? String(whole) : `${whole}.${rest}`
}

/** "12.5" → 1250; null when it is not a percent with at most 2 decimals. */
export function textToRate(text: string): number | null {
  const m = /^(\d{1,3})(?:\.(\d{1,2}))?$/.exec(text.trim())
  if (!m) return null
  return Number(m[1]) * 100 + Number((m[2] ?? '').padEnd(2, '0'))
}
