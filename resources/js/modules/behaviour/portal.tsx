import { useQuery } from '@tanstack/react-query'
import { useParams } from '@tanstack/react-router'
import { Page as PortalPage } from '@/modules/portal/pages'
import { useTranslation } from 'react-i18next'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { behaviourApi } from './api'

/** /portal/behaviour/:id — records shared with the family (D147). */
export function BehaviourPortalPage() {
  const { id } = useParams({ from: '/_authenticated/portal/behaviour/$id' })
  const { t } = useTranslation()
  const dates = useDates()
  const list = useQuery({
    queryKey: ['behaviour', 'portal', id],
    queryFn: () => behaviourApi.portal(id),
  }).data?.data

  return (
    <PortalPage title={t('behaviour.portal.page')}>
      {list?.length === 0 && (
        <p className='text-muted-foreground'>{t('behaviour.portal.empty')}</p>
      )}
      {list && list.length > 0 && (
        <ul className='grid gap-3' aria-label={t('behaviour.portal.page')}>
          {list.map((r) => (
            <li key={r.id} className='grid min-w-0 gap-1 rounded-lg border p-3'>
              <div className='flex flex-wrap items-start justify-between gap-2'>
                <p className='font-medium [overflow-wrap:anywhere]'>
                  {r.category}
                </p>
                <Badge variant={r.kind === 'merit' ? 'default' : 'secondary'}>
                  {t(`behaviour.kinds.${r.kind}`)}
                </Badge>
              </div>
              <p className='text-sm text-muted-foreground'>
                {dates.day(r.happened_on)}
              </p>
              {r.details && (
                <p className='text-sm [overflow-wrap:anywhere] whitespace-pre-line'>
                  {r.details}
                </p>
              )}
            </li>
          ))}
        </ul>
      )}
    </PortalPage>
  )
}
