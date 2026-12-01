import { AlertTriangle } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useSchoolFormat } from '@/lib/session'

/** Tells everyone when Super Admin has made the school read-only or paused it. */
export function SchoolStatusBanner() {
  const { t } = useTranslation()
  const { status } = useSchoolFormat()
  if (status === 'active') return null

  return (
    <div
      role='status'
      className='flex items-center gap-2 border-b border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100'
    >
      <AlertTriangle className='size-4 shrink-0' aria-hidden />
      {t(`school.status.${status}`)}
    </div>
  )
}
