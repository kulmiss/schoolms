import { Link } from '@tanstack/react-router'
import { AlertTriangle } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useMe, useSchoolFormat } from '@/lib/session'
import { useDates } from '@/lib/use-dates'

const BANNER =
  'flex flex-wrap items-center gap-2 border-b border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100'

/** Days before the end when the owner starts to see the banner (the first reminder, D164). */
const WARN_DAYS = 14

/**
 * Tells everyone when Super Admin has made the school read-only or paused it, and tells the
 * owner when the paid plan is about to end, has ended (grace days) or ran out (read-only).
 */
export function SchoolStatusBanner() {
  const { t } = useTranslation()
  const { status } = useSchoolFormat()
  const billing = useMe()?.billing ?? null
  const dates = useDates()

  // A status Super Admin set by hand comes first; the plan's own read-only state is the owner's banner.
  if (billing && (billing.read_only || status === 'active')) {
    const { days_left: left, ends_on: ends } = billing
    let text: string | null = null

    if (billing.read_only) {
      text = t('billing.banner.readOnly')
    } else if (left !== null && ends !== null && left < 0) {
      const grace = new Date(`${ends}T00:00:00Z`)
      grace.setUTCDate(grace.getUTCDate() + billing.grace_days)
      text = t('billing.banner.grace', {
        date: dates.day(grace.toISOString().slice(0, 10)),
      })
    } else if (left === 0) {
      text = t('billing.banner.today')
    } else if (left !== null && ends !== null && left <= WARN_DAYS) {
      text = t('billing.banner.soon', { count: left, date: dates.day(ends) })
    }

    if (text !== null) {
      return (
        <div role='status' className={BANNER}>
          <AlertTriangle className='size-4 shrink-0' aria-hidden />
          <span>{text}</span>
          <Link
            to='/settings/billing'
            className='font-medium underline underline-offset-4'
          >
            {t('billing.banner.action')}
          </Link>
        </div>
      )
    }
  }

  if (status === 'active') return null

  return (
    <div role='status' className={BANNER}>
      <AlertTriangle className='size-4 shrink-0' aria-hidden />
      {t(`school.status.${status}`)}
    </div>
  )
}
