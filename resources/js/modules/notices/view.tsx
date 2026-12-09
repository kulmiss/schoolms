import { useEffect } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from '@tanstack/react-router'
import { ArrowLeft, Download } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { noticesApi } from './api'

/** The page of one notice (/notices/:id). */
export function NoticePage() {
  const { id } = useParams({ from: '/_authenticated/notices/$id' })
  return <NoticeView id={id} />
}

/** One notice. Opening it marks it read; the sender sees who read it and can send it again. */
export function NoticeView({ id }: { id: string }) {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const notice = useQuery({
    queryKey: ['notices', 'one', id],
    queryFn: () => noticesApi.show(id),
  })
  const data = notice.data
  const readers = useQuery({
    queryKey: ['notices', 'readers', id],
    queryFn: () => noticesApi.readers(id),
    enabled: data?.manage === true,
  }).data?.data

  // Opening it marked it read: the inbox and the bell change.
  useEffect(() => {
    if (data) void client.invalidateQueries({ queryKey: ['notices', 'inbox'] })
  }, [data, client])

  const remind = () =>
    noticesApi
      .remind(id)
      .then((r) => {
        toast.success(t('notices.view.reminded', { count: r.sent }))
        void client.invalidateQueries({ queryKey: ['notices'] })
      })
      .catch((e: unknown) =>
        toast.error(e instanceof ApiError ? e.message : t('app.error'))
      )

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4'>
        <Link
          to='/notices'
          className='flex w-fit items-center gap-1 text-sm text-muted-foreground hover:underline'
        >
          <ArrowLeft className='size-4' aria-hidden /> {t('notices.title')}
        </Link>
        {notice.isError && (
          <p className='text-muted-foreground'>{t('notices.view.gone')}</p>
        )}
        {data && (
          <article className='grid max-w-3xl min-w-0 gap-3'>
            <h1 className='text-2xl font-semibold break-words'>{data.title}</h1>
            <p className='text-sm text-muted-foreground'>
              {data.from
                ? t('notices.fromOn', {
                    from: data.from,
                    when: dates.dateTime(data.sent_at),
                  })
                : dates.dateTime(data.sent_at)}
            </p>
            <p className='text-sm break-words text-muted-foreground'>
              {t('notices.to', { list: data.to.join(', ') })}
            </p>
            <div className='break-words whitespace-pre-wrap'>{data.body}</div>
            {data.has_file && (
              <Button
                variant='outline'
                className='w-fit'
                onClick={() =>
                  void noticesApi
                    .file(id, data.file_name ?? t('notices.view.fileName'))
                    .catch(() => toast.error(t('app.error')))
                }
              >
                <Download aria-hidden /> {t('notices.view.file')}
              </Button>
            )}
          </article>
        )}
        {data?.stats && (
          <section className='grid max-w-3xl min-w-0 gap-3'>
            <div className='flex flex-wrap items-center gap-3'>
              <h2 className='font-medium'>{t('notices.view.readers')}</h2>
              <Badge variant='secondary'>
                {t('notices.readCount', {
                  read: data.stats.read,
                  total: data.stats.recipients,
                })}
              </Badge>
              <Button
                size='sm'
                variant='outline'
                disabled={data.stats.read === data.stats.recipients}
                onClick={() => void remind()}
              >
                {t('notices.view.remind')}
              </Button>
            </div>
            {data.stats.reminded_at && (
              <p className='text-xs text-muted-foreground'>
                {t('notices.view.remindedAt', {
                  when: dates.dateTime(data.stats.reminded_at),
                })}
              </p>
            )}
            {readers && (
              <div className='overflow-x-auto rounded-md border'>
                <Table aria-label={t('notices.view.readers')}>
                  <TableHeader>
                    <TableRow>
                      <TableHead>{t('notices.view.name')}</TableHead>
                      <TableHead>{t('notices.view.as')}</TableHead>
                      <TableHead>{t('notices.view.readAt')}</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {readers.map((r, i) => (
                      <TableRow key={i}>
                        <TableCell>{r.name}</TableCell>
                        <TableCell>{t(`notices.as.${r.as}`)}</TableCell>
                        <TableCell>
                          {r.read_at
                            ? dates.dateTime(r.read_at)
                            : t('notices.view.notYet')}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            )}
          </section>
        )}
      </Main>
    </>
  )
}
