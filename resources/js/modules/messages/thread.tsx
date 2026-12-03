import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from '@tanstack/react-router'
import { ArrowLeft } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useDates } from '@/lib/use-dates'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { messagesApi } from './api'
import { Notes } from './index'

/** The page of one conversation (/messages/:id). */
export function ThreadPage() {
  const { id } = useParams({ from: '/_authenticated/messages/$id' })
  return <Thread id={id} />
}

/** One conversation: the messages, newest last, and a reply box for the two sides. */
export function Thread({ id }: { id: string }) {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const info = useQuery({
    queryKey: ['messages', 'info'],
    queryFn: messagesApi.info,
  }).data
  const thread = useQuery({
    queryKey: ['messages', 'one', id],
    queryFn: () => messagesApi.show(id),
  })
  const data = thread.data
  const [body, setBody] = useState('')
  const [busy, setBusy] = useState(false)

  // Opening it marked it read: the list changes.
  useEffect(() => {
    if (data) void client.invalidateQueries({ queryKey: ['messages', 'list'] })
  }, [data, client])

  const send = async (e: React.FormEvent) => {
    e.preventDefault()
    if (body.trim() === '') return
    setBusy(true)
    try {
      client.setQueryData(
        ['messages', 'one', id],
        await messagesApi.reply(id, body.trim())
      )
      setBody('')
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4'>
        <Link
          to='/messages'
          className='flex w-fit items-center gap-1 text-sm text-muted-foreground hover:underline'
        >
          <ArrowLeft className='size-4' aria-hidden /> {t('messages.title')}
        </Link>
        {thread.isError && (
          <p className='text-muted-foreground'>{t('messages.gone')}</p>
        )}
        {data && (
          <section className='grid max-w-3xl min-w-0 gap-3'>
            <h1 className='text-2xl font-semibold break-words'>
              {data.subject}
            </h1>
            <p className='text-sm break-words text-muted-foreground'>
              {t('messages.between', {
                parent: data.parent,
                school: data.school_side,
              })}
              {data.student && ` · ${data.student}`}
            </p>
            {info && <Notes info={info} />}
            <ol className='grid gap-2' aria-label={t('messages.thread')}>
              {data.messages.map((m) => (
                <li
                  key={m.id}
                  className={`grid max-w-[85%] min-w-0 gap-1 rounded-lg border px-3 py-2 ${m.mine ? 'justify-self-end bg-primary/5' : 'justify-self-start'}`}
                >
                  <span className='text-xs text-muted-foreground'>
                    {m.from} · {dates.dateTime(m.at)}
                  </span>
                  <span className='break-words whitespace-pre-wrap'>
                    {m.body}
                  </span>
                </li>
              ))}
            </ol>
            {data.can_reply ? (
              <form className='grid gap-2' onSubmit={send}>
                <Label htmlFor='reply-body'>{t('messages.reply')}</Label>
                <Textarea
                  id='reply-body'
                  value={body}
                  maxLength={2000}
                  rows={3}
                  onChange={(e) => setBody(e.target.value)}
                />
                <Button
                  type='submit'
                  className='w-fit'
                  disabled={busy || body.trim() === ''}
                >
                  {t('messages.send')}
                </Button>
              </form>
            ) : (
              <p className='text-sm text-muted-foreground'>
                {t('messages.readOnly')}
              </p>
            )}
          </section>
        )}
      </Main>
    </>
  )
}
