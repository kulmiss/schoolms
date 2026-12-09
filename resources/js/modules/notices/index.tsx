import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Link } from '@tanstack/react-router'
import { Paperclip, Plus } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useCan } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { noticesApi, type NoticeSummary } from './api'
import { ComposeDialog } from './compose'
import { GroupsTab } from './groups'

/** Notices: what was sent to me; sending, sent notices and groups for staff (D126–D129). */
export function NoticesPage() {
  const { t } = useTranslation()
  const can = useCan()
  const [composing, setComposing] = useState(false)
  const sends = can('notices.send')

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <div className='flex flex-wrap items-start justify-between gap-3'>
          <PageTitle
            title={t('notices.title')}
            description={t('notices.description')}
          />
          {sends && (
            <Button onClick={() => setComposing(true)}>
              <Plus aria-hidden /> {t('notices.new')}
            </Button>
          )}
        </div>
        <Tabs defaultValue='inbox' className='gap-4'>
          <TabsList className='max-w-full justify-start overflow-x-auto'>
            <TabsTrigger value='inbox'>{t('notices.tabs.inbox')}</TabsTrigger>
            {sends && (
              <TabsTrigger value='sent'>{t('notices.tabs.sent')}</TabsTrigger>
            )}
            {can('notices.send_all') && (
              <TabsTrigger value='groups'>
                {t('notices.tabs.groups')}
              </TabsTrigger>
            )}
          </TabsList>
          <TabsContent value='inbox'>
            <InboxTab />
          </TabsContent>
          {sends && (
            <TabsContent value='sent'>
              <SentTab />
            </TabsContent>
          )}
          {can('notices.send_all') && (
            <TabsContent value='groups'>
              <GroupsTab />
            </TabsContent>
          )}
        </Tabs>
        {composing && <ComposeDialog onClose={() => setComposing(false)} />}
      </Main>
    </>
  )
}

function Pager({
  page,
  more,
  onPage,
}: {
  page: number
  more: boolean
  onPage: (page: number) => void
}) {
  const { t } = useTranslation()
  if (page === 1 && !more) return null
  return (
    <div className='flex gap-2'>
      <Button
        variant='outline'
        size='sm'
        disabled={page === 1}
        onClick={() => onPage(page - 1)}
      >
        {t('notices.newer')}
      </Button>
      <Button
        variant='outline'
        size='sm'
        disabled={!more}
        onClick={() => onPage(page + 1)}
      >
        {t('notices.older')}
      </Button>
    </div>
  )
}

function Meta({ notice }: { notice: NoticeSummary }) {
  const { t } = useTranslation()
  const dates = useDates()
  return (
    <span className='text-xs text-muted-foreground'>
      {notice.from
        ? t('notices.fromOn', {
            from: notice.from,
            when: dates.dateTime(notice.sent_at),
          })
        : dates.dateTime(notice.sent_at)}
    </span>
  )
}

function InboxTab() {
  const { t } = useTranslation()
  const [page, setPage] = useState(1)
  const inbox = useQuery({
    queryKey: ['notices', 'inbox', page],
    queryFn: () => noticesApi.inbox(page),
    placeholderData: keepPreviousData,
  })
  const data = inbox.data

  if (!data) return null
  if (data.data.length === 0)
    return <p className='text-muted-foreground'>{t('notices.none')}</p>

  return (
    <div className='grid gap-3'>
      <ul className='grid gap-2' aria-label={t('notices.tabs.inbox')}>
        {data.data.map((n) => (
          <li key={n.id}>
            <Link
              to='/notices/$id'
              params={{ id: n.id }}
              className='grid min-w-0 gap-1 rounded-md border px-3 py-2 hover:bg-accent'
            >
              <span className='flex min-w-0 items-center gap-2'>
                <span className={`truncate ${n.read ? '' : 'font-semibold'}`}>
                  {n.title}
                </span>
                {!n.read && <Badge>{t('notices.unread')}</Badge>}
                {n.has_file && (
                  <Paperclip
                    className='size-4 shrink-0'
                    aria-label={t('notices.hasFile')}
                  />
                )}
              </span>
              <Meta notice={n} />
              <span className='line-clamp-2 text-sm break-words text-muted-foreground'>
                {n.excerpt}
              </span>
            </Link>
          </li>
        ))}
      </ul>
      <Pager page={page} more={data.more} onPage={setPage} />
    </div>
  )
}

function SentTab() {
  const { t } = useTranslation()
  const [page, setPage] = useState(1)
  const sent = useQuery({
    queryKey: ['notices', 'sent', page],
    queryFn: () => noticesApi.sent(page),
    placeholderData: keepPreviousData,
  })
  const data = sent.data

  if (!data) return null
  if (data.data.length === 0)
    return <p className='text-muted-foreground'>{t('notices.noneSent')}</p>

  return (
    <div className='grid gap-3'>
      {data.all && (
        <p className='text-sm text-muted-foreground'>{t('notices.seeAll')}</p>
      )}
      <ul className='grid gap-2' aria-label={t('notices.tabs.sent')}>
        {data.data.map((n) => (
          <li key={n.id}>
            <Link
              to='/notices/$id'
              params={{ id: n.id }}
              className='grid min-w-0 gap-1 rounded-md border px-3 py-2 hover:bg-accent'
            >
              <span className='flex min-w-0 flex-wrap items-center gap-2'>
                <span className='truncate font-medium'>{n.title}</span>
                <Badge variant='secondary'>
                  {t('notices.readCount', {
                    read: n.read,
                    total: n.recipients,
                  })}
                </Badge>
              </span>
              <Meta notice={n} />
              <span className='text-sm break-words text-muted-foreground'>
                {t('notices.to', { list: n.to.join(', ') })}
              </span>
            </Link>
          </li>
        ))}
      </ul>
      <Pager page={page} more={data.more} onPage={setPage} />
    </div>
  )
}
