import { useTranslation } from 'react-i18next'
import { formatDate, formatDateTime, formatDay } from './dates'
import { useSchoolFormat } from './session'

/** Date formatters that follow the school's time zone, calendar and date format. */
export function useDates() {
  const school = useSchoolFormat()
  const { t } = useTranslation()
  const mark = school.calendar === 'ethiopian' ? ` ${t('dates.ec')}` : ''

  return {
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
