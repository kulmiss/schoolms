import { useLayoutEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { currencyDecimals, formatMoney } from '@/lib/money'

export type Unit = 'count' | 'money' | 'percent'

export type Series = {
  key: string
  /** Already translated. */
  label: string
  values: (number | null)[]
}

/** Series colours in a fixed order (blue, then orange); a series keeps its colour by its place. */
export const SERIES_COLORS = ['var(--chart-1)', 'var(--chart-2)'] as const

export function seriesColor(index: number): string {
  return SERIES_COLORS[index % SERIES_COLORS.length]!
}

/** Whole minor units (cents) → "1250.50" for the currency, exactly (no floats). */
export function minorToText(minor: number, currency: string): string {
  const decimals = currencyDecimals(currency)
  const negative = minor < 0
  const digits = String(Math.abs(Math.trunc(minor))).padStart(decimals + 1, '0')
  const text =
    decimals === 0
      ? digits
      : `${digits.slice(0, -decimals)}.${digits.slice(-decimals)}`
  return negative ? `-${text}` : text
}

/** Formats values of a unit: full (tooltips, tables, numbers) and short (axis ticks). */
export function useValueFormat(unit: Unit, currency: string) {
  const { i18n, t } = useTranslation()
  const locale = i18n.language
  const full = (v: number | null): string => {
    if (v === null) return t('charts.noData')
    if (unit === 'money')
      return formatMoney(minorToText(v, currency), currency, locale)
    if (unit === 'percent')
      return `${new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }).format(v)}%`
    return new Intl.NumberFormat(locale).format(v)
  }
  const short = (v: number): string => {
    if (unit === 'percent') return `${v}%`
    const major = unit === 'money' ? v / 10 ** currencyDecimals(currency) : v
    return new Intl.NumberFormat(locale, {
      notation: 'compact',
      maximumFractionDigits: 1,
    }).format(major)
  }
  return { full, short }
}

/**
 * A round axis: steps of 1, 2, 2.5 or 5 (× 10, 100…), at most 5 of them, the top at or just above
 * the biggest value. Percent always runs 0–100. Count and money steps are whole units.
 */
export function niceScale(
  max: number,
  unit: Unit,
  currency = 'USD'
): { top: number; ticks: number[] } {
  if (unit === 'percent') return { top: 100, ticks: [0, 25, 50, 75, 100] }
  const factor = unit === 'money' ? 10 ** currencyDecimals(currency) : 1
  const major = Math.max(max / factor, 1)
  const raw = major / 5
  const power = 10 ** Math.floor(Math.log10(raw))
  const step =
    [1, 2, 2.5, 5, 10].map((m) => m * power).find((s) => s >= raw) ?? 10 * power
  const whole = Math.max(1, Math.ceil(step))
  const count = Math.max(1, Math.ceil(major / whole))
  const ticks = Array.from({ length: count + 1 }, (_, i) => i * whole * factor)
  return { top: count * whole * factor, ticks }
}

/** The width of a box in pixels, following its size (charts are drawn at their real size, so text never shrinks). */
export function useWidth<T extends HTMLElement>(fallback = 600) {
  const ref = useRef<T>(null)
  const [width, setWidth] = useState(fallback)
  // Measured before the first paint, so a chart never shows at the wrong size.
  useLayoutEffect(() => {
    const el = ref.current
    if (!el) return
    const measure = () => {
      if (el.clientWidth > 0) setWidth(el.clientWidth)
    }
    measure()
    const observer = new ResizeObserver(measure)
    observer.observe(el)
    return () => observer.disconnect()
  }, [])
  return [ref, width] as const
}
