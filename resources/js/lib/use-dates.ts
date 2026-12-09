import { useTranslation } from 'react-i18next'
import { formatDate, formatDateTime, formatDay } from './dates'
import { type MonthRef } from './month-grid'
import { useSchoolFormat } from './session'

/** Date formatters that follow the school's time zone, calendar and date format. */
export function useDates() {
  const school = useSchoolFormat()
  const { t } = useTranslation()
  const mark = school.calendar === 'ethiopian' ? ` ${t('dates.ec')}` : ''

  const { i18n } = useTranslation()
  const monthNames =
    school.calendar === 'ethiopian'
      ? (t('ethiopian.months', { returnObjects: true }) as string[])
      : Array.from({ length: 12 }, (_, i) =>
          new Intl.DateTimeFormat(i18n.language, {
            month: 'long',
            timeZone: 'UTC',
          }).format(new Date(Date.UTC(2026, i, 15)))
        )

  return {
    /** "September 2026", or "Meskerem 2019 E.C." in Ethiopian-calendar schools. */
    month: (ref: MonthRef) =>
      `${monthNames[ref.month - 1] ?? ''} ${ref.year}${mark}`,
    date: (iso: string) => formatDate(iso, school, mark),
    dateTime: (iso: string) => formatDateTime(iso, school, mark),
    /** A calendar day (YYYY-MM-DD) with no time: no time zone may move it. */
    day: (isoDay: string) => {
      const [year, month, d] = isoDay.split('-').map(Number) as [
        number,
        number,
        number,
      ]
      return (
        formatDay(
          { year, month, day: d },
          school.date_format,
          school.calendar
        ) + mark
      )
    },
  }
}
