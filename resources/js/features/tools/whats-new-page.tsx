import { useEffect } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { get, post } from '@/lib/api'
import { sessionQuery } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'

interface Post {
  id: string
  title: string
  body: string
  published_at: string
  new: boolean
}

/** "What's new" from SchoolMS. Opening the page marks the posts as seen. */
export function WhatsNewPage() {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const posts = useQuery({
    queryKey: ['whats-new'],
    queryFn: () => get<{ data: Post[]; unread: number }>('/whats-new'),
  })
  const unread = posts.data?.unread ?? 0

  useEffect(() => {
    if (unread === 0) return
    void post('/whats-new/seen')
      .then(() => client.invalidateQueries({ queryKey: sessionQuery.queryKey }))
      .catch(() => undefined)
  }, [unread, client])

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('whatsNew.title')}
          description={t('whatsNew.desc')}
        />
        {!posts.data ? (
          <p role='status'>{t('app.loading')}</p>
        ) : posts.data.data.length === 0 ? (
          <p className='text-sm text-muted-foreground'>{t('whatsNew.empty')}</p>
        ) : (
          <ul className='max-w-2xl space-y-4'>
            {posts.data.data.map((p) => (
              <li key={p.id} className='rounded-md border p-4'>
                <h2 className='font-medium'>
                  {p.title} {p.new && <Badge>{t('whatsNew.new')}</Badge>}
                </h2>
                <p className='text-sm text-muted-foreground'>
                  {dates.date(p.published_at)}
                </p>
                <p className='mt-2 text-sm break-words whitespace-pre-line'>
                  {p.body}
                </p>
              </li>
            ))}
          </ul>
        )}
      </Main>
    </>
  )
}
