import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { daysInMonth, fromIsoDate, toIsoDate } from '@/lib/ethiopian'
import { useSchoolFormat } from '@/lib/session'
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

/**
 * A date input in the school's calendar. Gregorian schools get the browser's date
 * picker; Ethiopian schools pick day, month (13 months, Pagume included) and year in E.C.
 * The value is always an ISO Gregorian date, which is what the server stores.
 */
export function SchoolDateField(props: Props) {
  const { calendar } = useSchoolFormat()
  return calendar === 'ethiopian' ? (
    <EthiopianDateField {...props} />
  ) : (
    <Input
      id={props.id}
      type='date'
      value={props.value}
      aria-invalid={props.invalid || undefined}
      className={props.className}
      onChange={(e) => props.onChange(e.target.value)}
    />
  )
}

function EthiopianDateField({
  id,
  value,
  onChange,
  invalid,
  className,
}: Props) {
  const { t } = useTranslation()
  const start = value ? fromIsoDate(value) : null
  const [day, setDay] = useState(start ? String(start.day) : '')
  const [month, setMonth] = useState(start ? String(start.month) : '')
  const [year, setYear] = useState(start ? String(start.year) : '')

  const months = t('ethiopian.months', { returnObjects: true }) as string[]
  const maxDay =
    month && /^\d{4}$/.test(year)
      ? daysInMonth(Number(year), Number(month))
      : 30

  function emit(d: string, m: string, y: string) {
    const ok = /^\d{4}$/.test(y) && d !== '' && m !== ''
    if (!ok) return onChange('')
    const yy = Number(y)
    const mm = Number(m)
    const dd = Number(d)
    // A day that no longer exists (for example Pagume 6 in a normal year) clears the date.
    onChange(
      dd <= daysInMonth(yy, mm)
        ? toIsoDate({ year: yy, month: mm, day: dd })
        : ''
    )
  }

  return (
    <div
      id={id}
      role='group'
      className={cn('grid grid-cols-[4.5rem_1fr_5.5rem] gap-2', className)}
    >
      <Select
        value={day}
        onValueChange={(d) => {
          setDay(d)
          emit(d, month, year)
        }}
      >
        <SelectTrigger
          aria-label={t('ethiopian.day')}
          aria-invalid={invalid || undefined}
        >
          <SelectValue placeholder={t('ethiopian.day')} />
        </SelectTrigger>
        <SelectContent>
          {Array.from({ length: maxDay }, (_, i) => String(i + 1)).map((d) => (
            <SelectItem key={d} value={d}>
              {d}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
      <Select
        value={month}
        onValueChange={(m) => {
          setMonth(m)
          emit(day, m, year)
        }}
      >
        <SelectTrigger
          aria-label={t('ethiopian.month')}
          aria-invalid={invalid || undefined}
        >
          <SelectValue placeholder={t('ethiopian.month')} />
        </SelectTrigger>
        <SelectContent>
          {months.map((name, i) => (
            <SelectItem key={name} value={String(i + 1)}>
              {name}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
      <Input
        aria-label={t('ethiopian.year')}
        inputMode='numeric'
        maxLength={4}
        placeholder={t('ethiopian.yearHint')}
        value={year}
        aria-invalid={invalid || undefined}
        onChange={(e) => {
          const y = e.target.value.replace(/\D/g, '')
          setYear(y)
          emit(day, month, y)
        }}
      />
    </div>
  )
}
