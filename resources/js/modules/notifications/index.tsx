import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate } from '@tanstack/react-router'
import { Bell } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { moduleOn, useMe } from '@/lib/session'
import { Button } from '@/components/ui/button'
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from '@/components/ui/popover'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { type NotificationItem, notificationsApi } from './api'
import { PushCard } from './preferences'
import { pushSupported, turnPushOn } from './push'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

function when(at: string | null, language: string): string {
  if (!at) return ''
  return new Intl.DateTimeFormat(language, {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(at))
}

/** The bell in the header: how many are unread, and the latest ones. */
export function NotificationBell() {
  const { t } = useTranslation()
  const me = useMe()
  const on = me?.school != null && moduleOn(me, 'notifications')
  const [open, setOpen] = useState(false)
  const unread = useQuery({
    queryKey: ['notifications', 'unread'],
    queryFn: notificationsApi.unread,
    enabled: on,
    refetchInterval: 60_000,
  })
  usePushQuestion(on)
  if (!on) return null
  const count = unread.data?.unread ?? 0

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button
          variant='ghost'
          size='icon'
          className='relative'
          aria-label={
            count > 0
              ? t('notifications.bellUnread', { count })
              : t('notifications.bell')
          }
        >
          <Bell />
          {count > 0 && (
            <span className='absolute -end-0.5 -top-0.5 min-w-4 rounded-full bg-destructive px-1 text-[10px] leading-4 font-semibold text-white'>
              {count > 99 ? '99+' : count}
            </span>
          )}
        </Button>
      </PopoverTrigger>
      <PopoverContent align='end' className='w-80 p-0'>
        {open && <Latest onDone={() => setOpen(false)} />}
      </PopoverContent>
    </Popover>
  )
}

const ASKED = 'schoolms.push-asked'

/**
 * Asks once on this device, politely, whether to turn push on (brief: "asked politely after
 * login"). Only when the school uses push and the browser has not been asked yet.
 */
function usePushQuestion(on: boolean) {
  const { t } = useTranslation()
  const prefs = useQuery({
    queryKey: ['notifications', 'preferences'],
    queryFn: notificationsApi.preferences,
    enabled: on && pushSupported() && Notification.permission === 'default',
    staleTime: 300_000,
  })
  const key = prefs.data?.push_key ?? ''
  const pushOn = prefs.data?.school_channels.includes('push') ?? false

  useEffect(() => {
    if (key === '' || !pushOn) return
    try {
      if (localStorage.getItem(ASKED) !== null) return
      localStorage.setItem(ASKED, '1')
    } catch {
      return
    }
    toast(t('notifications.push.ask'), {
      duration: 15_000,
      action: {
        label: t('notifications.push.turnOn'),
        onClick: () => void turnPushOn(key),
      },
      cancel: { label: t('notifications.push.askLater'), onClick: () => {} },
    })
  }, [key, pushOn, t])
}

function Latest({ onDone }: { onDone: () => void }) {
  const { t } = useTranslation()
  const list = useQuery({
    queryKey: ['notifications', 'list', 1],
    queryFn: () => notificationsApi.list(1),
  })
  const items = list.data?.data.slice(0, 6) ?? []

  return (
    <div className='grid'>
      <div className='border-b px-3 py-2 text-sm font-medium'>
        {t('notifications.title')}
      </div>
      {list.data && items.length === 0 && (
        <p className='px-3 py-4 text-sm text-muted-foreground'>
          {t('notifications.none')}
        </p>
      )}
      <ul className='max-h-96 overflow-y-auto'>
        {items.map((n) => (
          <Row key={n.id} item={n} compact onOpen={onDone} />
        ))}
      </ul>
      <Link
        to='/notifications'
        onClick={onDone}
        className='border-t px-3 py-2 text-center text-sm underline-offset-4 hover:underline'
      >
        {t('notifications.seeAll')}
      </Link>
    </div>
  )
}

function Row({
  item,
  compact = false,
  onOpen,
}: {
  item: NotificationItem
  compact?: boolean
  onOpen?: () => void
}) {
  const { t, i18n } = useTranslation()
  const client = useQueryClient()
  const navigate = useNavigate()

  async function open() {
    try {
      if (!item.read) await notificationsApi.read(item.id)
    } catch (e) {
      failed(e, t('app.error'))
    }
    void client.invalidateQueries({ queryKey: ['notifications'] })
    onOpen?.()
    if (item.url) void navigate({ to: item.url })
  }

  return (
    <li className='border-b last:border-0'>
      <button
        type='button'
        onClick={() => void open()}
        className={`grid w-full gap-0.5 px-3 py-2 text-start text-sm hover:bg-muted ${item.read ? 'text-muted-foreground' : ''}`}
      >
        <span className='flex items-center gap-2 font-medium'>
          {!item.read && (
            <span
              className='size-2 shrink-0 rounded-full bg-primary'
              aria-label={t('notifications.new')}
            />
          )}
          {item.title}
        </span>
        <span className={compact ? 'line-clamp-2' : 'whitespace-pre-line'}>
          {item.body}
        </span>
        <span className='text-xs text-muted-foreground'>
          {when(item.at, i18n.language)}
        </span>
      </button>
    </li>
  )
}

/** All my notifications, newest first. */
export function NotificationsPage() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [page, setPage] = useState(1)
  const list = useQuery({
    queryKey: ['notifications', 'list', page],
    queryFn: () => notificationsApi.list(page),
  })
  const data = list.data

  async function readAll() {
    try {
      await notificationsApi.readAll()
      void client.invalidateQueries({ queryKey: ['notifications'] })
    } catch (e) {
      failed(e, t('app.error'))
    }
  }

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('notifications.title')}
          description={t('notifications.description')}
        />
        <PushCard />
        <div className='flex flex-wrap items-center gap-2'>
          {data && data.unread > 0 && (
            <Button variant='outline' onClick={() => void readAll()}>
              {t('notifications.readAll')}
            </Button>
          )}
          <Button variant='ghost' asChild>
            <Link to='/settings/notifications'>
              {t('notifications.choose')}
            </Link>
          </Button>
        </div>
        {data && data.data.length === 0 && (
          <p className='text-muted-foreground'>{t('notifications.none')}</p>
        )}
        {data && data.data.length > 0 && (
          <ul className='rounded-md border'>
            {data.data.map((n) => (
              <Row key={n.id} item={n} />
            ))}
          </ul>
        )}
        {data && (page > 1 || data.more) && (
          <div className='flex justify-end gap-2'>
            <Button
              variant='outline'
              size='sm'
              disabled={page <= 1}
              onClick={() => setPage((p) => p - 1)}
            >
              {t('notifications.newer')}
            </Button>
            <Button
              variant='outline'
              size='sm'
              disabled={!data.more}
              onClick={() => setPage((p) => p + 1)}
            >
              {t('notifications.older')}
            </Button>
          </div>
        )}
      </Main>
    </>
  )
}
