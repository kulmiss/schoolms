import { daysInMonth, fromIsoDate, toIsoDate } from './ethiopian'
import { type SchoolFormat } from './types'

export interface MonthRef {
  year: number
  /** 1-12 (Gregorian) or 1-13 (Ethiopian, 13 = Pagume). */
  month: number
}

export interface GridDay {
  iso: string
  /** Day number in the school calendar. */
  day: number
  inMonth: boolean
  /** 0 = Sunday ... 6 = Saturday. */
  weekday: number
}

const pad = (n: number, w = 2) => String(n).padStart(w, '0')

function isoAdd(iso: string, days: number): string {
  const d = new Date(`${iso}T00:00:00Z`)
  d.setUTCDate(d.getUTCDate() + days)
  return d.toISOString().slice(0, 10)
}

function weekdayOf(iso: string): number {
  return new Date(`${iso}T00:00:00Z`).getUTCDay()
}

/** First day and length of a month, in ISO (Gregorian) dates. */
export function monthBounds(
  calendar: SchoolFormat['calendar'],
  ref: MonthRef
): { first: string; length: number } {
  if (calendar === 'ethiopian') {
    return {
      first: toIsoDate({ year: ref.year, month: ref.month, day: 1 }),
      length: daysInMonth(ref.year, ref.month),
    }
  }
  const length = new Date(Date.UTC(ref.year, ref.month, 0)).getUTCDate()
  return { first: `${pad(ref.year, 4)}-${pad(ref.month)}-01`, length }
}

/** The month that holds a day, in the school calendar. */
export function monthOf(
  calendar: SchoolFormat['calendar'],
  iso: string
): MonthRef {
  if (calendar === 'ethiopian') {
    const e = fromIsoDate(iso)
    return { year: e.year, month: e.month }
  }
  const [y, m] = iso.split('-').map(Number) as [number, number]
  return { year: y, month: m }
}

export function shiftMonth(
  calendar: SchoolFormat['calendar'],
  ref: MonthRef,
  by: 1 | -1
): MonthRef {
  const months = calendar === 'ethiopian' ? 13 : 12
  const index = ref.year * months + (ref.month - 1) + by
  return { year: Math.floor(index / months), month: (index % months) + 1 }
}

/** Whole weeks that cover the month, starting on the school's first weekday. */
export function monthGrid(
  calendar: SchoolFormat['calendar'],
  ref: MonthRef,
  weekStart: number
): GridDay[] {
  const { first, length } = monthBounds(calendar, ref)
  const lead = (weekdayOf(first) - weekStart + 7) % 7
  const last = isoAdd(first, length - 1)
  const trail = (weekStart + 6 - weekdayOf(last) + 7) % 7
  const days: GridDay[] = []

  for (let i = -lead; i < length + trail; i++) {
    const iso = isoAdd(first, i)
    days.push({
      iso,
      day:
        calendar === 'ethiopian'
          ? fromIsoDate(iso).day
          : Number(iso.slice(8, 10)),
      inMonth: i >= 0 && i < length,
      weekday: weekdayOf(iso),
    })
  }

  return days
}
