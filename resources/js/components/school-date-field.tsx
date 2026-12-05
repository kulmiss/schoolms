import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import {
  daysInMonth as ethiopianDays,
  fromIsoDate,
  toIsoDate,
} from '@/lib/ethiopian'
import { useSchoolFormat } from '@/lib/session'
import { type SchoolFormat } from '@/lib/types'
import { cn } from '@/lib/utils'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'

type Props = {
  id: string
  /** ISO date (YYYY-MM-DD) or '' when empty or incomplete. */
  value: string
  onChange: (iso: string) => void
  invalid?: boolean
  className?: string
}

const pad = (n: number, w = 2) => String(n).padStart(w, '0')

function daysIn(
  calendar: SchoolFormat['calendar'],
  year: number,
  month: number
): number {
  return calendar === 'ethiopian'
    ? ethiopianDays(year, month)
    : new Date(Date.UTC(year, month, 0)).getUTCDate()
}

function toIso(
  calendar: SchoolFormat['calendar'],
  year: number,
  month: number,
  day: number
): string {
  return calendar === 'ethiopian'
    ? toIsoDate({ year, month, day })
    : `${pad(year, 4)}-${pad(month)}-${pad(day)}`
}

function split(calendar: SchoolFormat['calendar'], iso: string) {
  if (!iso) return null
  if (calendar === 'ethiopian') return fromIsoDate(iso)
  const [year, month, day] = iso.split('-').map(Number) as [
    number,
    number,
    number,
  ]
  return { year, month, day }
}

/**
 * A date in the school's own calendar: day, month name and year, in the order of the
 * school's date format. Ethiopian schools get 13 months (Pagume) and E.C. years.
 * The browser's date picker is not used: it shows the browser's format, which may
 * differ from the school's (12/01 could be read as 1 December or 12 January).
 * The value is always an ISO Gregorian date, which is what the server stores.
 */
export function SchoolDateField({
  id,
  value,
  onChange,
  invalid,
  className,
}: Props) {
  const { t, i18n } = useTranslation()
  const { calendar, date_format } = useSchoolFormat()
  const start = split(calendar, value)
  const [day, setDay] = useState(start ? String(start.day) : '')
  const [month, setMonth] = useState(start ? String(start.month) : '')
  const [year, setYear] = useState(start ? String(start.year) : '')

  const months =
    calendar === 'ethiopian'
      ? (t('ethiopian.months', { returnObjects: true }) as string[])
      : Array.from({ length: 12 }, (_, i) =>
          new Intl.DateTimeFormat(i18n.language, {
            month: 'long',
            timeZone: 'UTC',
          }).format(new Date(Date.UTC(2026, i, 15)))
        )
  const maxDay =
    month && /^\d{4}$/.test(year)
      ? daysIn(calendar, Number(year), Number(month))
      : calendar === 'ethiopian'
        ? 30
        : 31

  function emit(d: string, m: string, y: string) {
    if (!/^\d{4}$/.test(y) || d === '' || m === '') return onChange('')
    const [yy, mm, dd] = [Number(y), Number(m), Number(d)]
    // A day that does not exist in that month (31 April, Pagume 6 in a normal year) clears the date.
    onChange(dd <= daysIn(calendar, yy, mm) ? toIso(calendar, yy, mm, dd) : '')
  }

  const dayPart = (
    <Select
      key='d'
      value={day}
      onValueChange={(d) => {
        setDay(d)
        emit(d, month, year)
      }}
    >
      <SelectTrigger
        className='w-full'
        aria-label={t('dates.day')}
        aria-invalid={invalid || undefined}
      >
        <SelectValue placeholder={t('dates.day')} />
      </SelectTrigger>
      <SelectContent>
        {Array.from({ length: maxDay }, (_, i) => String(i + 1)).map((d) => (
          <SelectItem key={d} value={d}>
            {d}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  )
  const monthPart = (
    <Select
      key='m'
      value={month}
      onValueChange={(m) => {
        setMonth(m)
        emit(day, m, year)
      }}
    >
      <SelectTrigger
        className='w-full'
        aria-label={t('dates.month')}
        aria-invalid={invalid || undefined}
      >
        <SelectValue placeholder={t('dates.month')} />
      </SelectTrigger>
      <SelectContent>
        {months.map((name, i) => (
          <SelectItem key={name} value={String(i + 1)}>
            {name}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  )
  const yearPart = (
    <Input
      key='y'
      aria-label={
        calendar === 'ethiopian' ? t('ethiopian.year') : t('dates.year')
      }
      inputMode='numeric'
      maxLength={4}
      placeholder={
        calendar === 'ethiopian' ? t('ethiopian.yearHint') : t('dates.yearHint')
      }
      value={year}
      aria-invalid={invalid || undefined}
      onChange={(e) => {
        const y = e.target.value.replace(/\D/g, '')
        setYear(y)
        emit(day, month, y)
      }}
    />
  )

  const order =
    date_format === 'YYYY-MM-DD'
      ? {
          parts: [yearPart, monthPart, dayPart],
          cols: 'grid-cols-[4.5rem_minmax(0,1fr)_4rem]',
        }
      : date_format === 'MM/DD/YYYY'
        ? {
            parts: [monthPart, dayPart, yearPart],
            cols: 'grid-cols-[minmax(0,1fr)_4rem_4.5rem]',
          }
        : {
            parts: [dayPart, monthPart, yearPart],
            cols: 'grid-cols-[4rem_minmax(0,1fr)_4.5rem]',
          }

  return (
    <div
      id={id}
      role='group'
      className={cn('grid gap-2', order.cols, className)}
    >
      {order.parts}
    </div>
  )
}
