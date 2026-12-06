import { useQuery } from '@tanstack/react-query'
import { useParams } from '@tanstack/react-router'
import { Page as PortalPage } from '@/modules/portal/pages'
import { useTranslation } from 'react-i18next'
import { useDates } from '@/lib/use-dates'
import { diaryApi } from './api'

/** /portal/diary/:id — what the child's class did, when the class shares its diary (D160). */
export function DiaryPortalPage() {
  const { id } = useParams({ from: '/_authenticated/portal/diary/$id' })
  const { t } = useTranslation()
  const dates = useDates()
  const data = useQuery({
    queryKey: ['diary', 'portal', id],
    queryFn: () => diaryApi.portal(id),
  }).data

  return (
    <PortalPage title={t('diary.portal.page')}>
      {data && !data.shown && (
        <p className='text-muted-foreground'>{t('diary.portal.notShown')}</p>
      )}
      {data?.shown && data.data.length === 0 && (
        <p className='text-muted-foreground'>{t('diary.portal.empty')}</p>
      )}
      {data?.shown && data.data.length > 0 && (
        <ul className='grid gap-2' aria-label={t('diary.portal.page')}>
          {data.data.map((e) => (
            <li
              key={e.id}
              className='grid min-w-0 gap-1 rounded-md border px-3 py-2'
            >
              <p className='text-sm text-muted-foreground'>
                {[dates.day(e.on_date), e.subject, e.lesson]
                  .filter(Boolean)
                  .join(' · ')}
              </p>
              <p className='[overflow-wrap:anywhere] whitespace-pre-line'>
                {e.taught}
              </p>
            </li>
          ))}
        </ul>
      )}
    </PortalPage>
  )
}
