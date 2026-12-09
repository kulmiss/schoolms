import { Wrench } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useMe } from '@/lib/session'
import { useDates } from '@/lib/use-dates'

/** Maintenance (D171): Super Admin's message and end time; nothing can be changed until then. */
export function MaintenanceBanner() {
  const { t } = useTranslation()
  const dates = useDates()
  const maintenance = useMe()?.maintenance ?? null

  if (!maintenance) return null

  return (
    <div
      role='status'
      className='flex flex-wrap items-center gap-2 border-b border-sky-300 bg-sky-50 px-4 py-2 text-sm text-sky-900 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-100'
    >
      <Wrench className='size-4 shrink-0' aria-hidden />
      <span className='min-w-0'>
        {maintenance.message}{' '}
        {maintenance.until &&
          t('maintenance.until', { time: dates.dateTime(maintenance.until) })}
      </span>
    </div>
  )
}
