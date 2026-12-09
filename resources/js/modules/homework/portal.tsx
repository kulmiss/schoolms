import { useMemo } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useParams } from '@tanstack/react-router'
import { Page as PortalPage } from '@/modules/portal/pages'
import { useTranslation } from 'react-i18next'
import { zonedParts } from '@/lib/dates'
import { useSchoolFormat } from '@/lib/session'
import { homeworkApi } from './api'
import { HomeworkRow } from './index'

const pad = (n: number) => String(n).padStart(2, '0')

/** /portal/homework/:id — one child's homework, for the student and their parents (D138). */
export function HomeworkPortalPage() {
  const { id } = useParams({ from: '/_authenticated/portal/homework/$id' })
  const { t } = useTranslation()
  const { timezone } = useSchoolFormat()
  const today = useMemo(() => {
    const p = zonedParts(new Date().toISOString(), timezone)
    return `${p.year}-${pad(p.month)}-${pad(p.day)}`
  }, [timezone])
  const list = useQuery({
    queryKey: ['homework', 'portal', id],
    queryFn: () => homeworkApi.portal(id),
  }).data?.data

  return (
    <PortalPage title={t('homework.portal.page')}>
      {list?.length === 0 && (
        <p className='text-muted-foreground'>{t('homework.portal.empty')}</p>
      )}
      {list && list.length > 0 && (
        <ul className='grid gap-3' aria-label={t('homework.portal.page')}>
          {/* Coming first (soonest first), then what is past due (latest first). */}
          {[
            ...list.filter((h) => h.due_on >= today),
            ...list.filter((h) => h.due_on < today).reverse(),
          ].map((h) => (
            <HomeworkRow
              key={h.id}
              item={h}
              showSection={false}
              overdue={h.due_on < today}
            />
          ))}
        </ul>
      )}
    </PortalPage>
  )
}
