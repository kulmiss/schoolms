import { FlaskConical } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useMe } from '@/lib/session'

/** On the live demo (D5): it resets every night and sends nothing for real. */
export function LiveDemoBanner() {
  const { t } = useTranslation()
  const demo = useMe()?.live_demo ?? null
  if (!demo) return null

  return (
    <div
      role='status'
      className='flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-violet-300 bg-violet-50 px-4 py-2 text-sm text-violet-950 dark:border-violet-800 dark:bg-violet-950 dark:text-violet-100'
    >
      <FlaskConical className='size-4 shrink-0' aria-hidden />
      <span className='min-w-0 flex-1'>{t('liveDemo.banner')}</span>
      {demo.signup_url && (
        <a
          href={demo.signup_url}
          className='font-semibold underline underline-offset-4'
        >
          {t('liveDemo.startFree')}
        </a>
      )}
    </div>
  )
}
