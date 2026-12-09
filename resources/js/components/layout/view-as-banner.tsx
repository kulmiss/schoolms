import { useState } from 'react'
import { Eye } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { post } from '@/lib/api'
import { reloadTo } from '@/lib/reload-to'
import { useMe } from '@/lib/session'
import { Button } from '@/components/ui/button'

/**
 * "Viewing as X — End" (D162). Shown on every page while the platform owner views the app
 * as a school user; End goes back to that school's page in Super Admin.
 */
export function ViewAsBanner() {
  const { t, i18n } = useTranslation()
  const viewAs = useMe()?.view_as ?? null
  const [ending, setEnding] = useState(false)

  if (!viewAs) return null

  const until = new Intl.DateTimeFormat(i18n.language, {
    timeStyle: 'short',
  }).format(new Date(viewAs.ends_at))

  async function end() {
    setEnding(true)
    try {
      const result = await post<{ school: string | null }>('/auth/view-as/end')
      reloadTo(result.school ? `/admin/schools/${result.school}` : '/admin')
    } catch {
      setEnding(false)
    }
  }

  return (
    <div
      role='status'
      className='flex flex-wrap items-center gap-2 border-b border-red-300 bg-red-50 px-4 py-2 text-sm text-red-900 dark:border-red-800 dark:bg-red-950 dark:text-red-100'
    >
      <Eye className='size-4 shrink-0' aria-hidden />
      <span className='min-w-0'>
        {t('viewAs.banner', {
          name: viewAs.name,
          school: viewAs.school,
          time: until,
        })}
      </span>
      <Button
        size='sm'
        variant='outline'
        className='h-7'
        disabled={ending}
        onClick={() => void end()}
      >
        {t('viewAs.end')}
      </Button>
    </div>
  )
}
