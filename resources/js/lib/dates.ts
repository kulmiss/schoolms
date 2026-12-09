import { fromIsoDate } from './ethiopian'
import { type DateFormat, type SchoolFormat } from './types'

export interface ZonedParts {
  year: number
  month: number
  day: number
  hour: number
  minute: number
}

/** The calendar day and clock time of an instant, in a time zone. */
export function zonedParts(iso: string, timeZone: string): ZonedParts {
  const parts = new Intl.DateTimeFormat('en-US', {
    timeZone,
    year: 'numeric',
    month: 'numeric',
    day: 'numeric',
    hour: 'numeric',
    minute: 'numeric',
    hourCycle: 'h23',
  }).formatToParts(new Date(iso))
  const get = (type: Intl.DateTimeFormatPartTypes) =>
    Number(parts.find((p) => p.type === type)?.value ?? 0)
  return {
    year: get('year'),
    month: get('month'),
    day: get('day'),
    hour: get('hour'),
    minute: get('minute'),
  }
}

const pad = (n: number, size = 2) => String(n).padStart(size, '0')

/** A calendar day in the school's format (Gregorian numbers or E.C. numbers). */
export function formatDay(
  day: { year: number; month: number; day: number },
  format: DateFormat,
  calendar: SchoolFormat['calendar']
): string {
  const d =
    calendar === 'ethiopian'
      ? fromIsoDate(`${pad(day.year, 4)}-${pad(day.month)}-${pad(day.day)}`)
      : day
  const [y, m, dd] = [pad(d.year, 4), pad(d.month), pad(d.day)]
  switch (format) {
    case 'MM/DD/YYYY':
      return `${m}/${dd}/${y}`
    case 'YYYY-MM-DD':
      return `${y}-${m}-${dd}`
    case 'DD.MM.YYYY':
      return `${dd}.${m}.${y}`
    default:
      return `${dd}/${m}/${y}`
  }
}

/**
 * Date + 24-hour time of an instant, as the school shows it.
 * `calendarMark` (for example " E.C.") goes right after the date.
 */
export function formatDateTime(
  iso: string,
  school: SchoolFormat,
  calendarMark = ''
): string {
  const p = zonedParts(iso, school.timezone)
  return `${formatDay(p, school.date_format, school.calendar)}${calendarMark} ${pad(p.hour)}:${pad(p.minute)}`
}

/** Only the date of an instant, as the school shows it. */
export function formatDate(
  iso: string,
  school: SchoolFormat,
  calendarMark = ''
): string {
  return (
    formatDay(
      zonedParts(iso, school.timezone),
      school.date_format,
      school.calendar
    ) + calendarMark
  )
}
