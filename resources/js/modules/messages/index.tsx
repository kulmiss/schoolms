import { useState } from 'react'
import {
  keepPreviousData,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'
import { Link, useNavigate } from '@tanstack/react-router'
import { Eye, Plus } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { ApiError } from '@/lib/api'
import { useCan } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Textarea } from '@/components/ui/textarea'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { type Info, messagesApi, type Start } from './api'
import { SettingsCard } from './settings'

/** "Messages may be seen by school leadership" (brief), and the office hours when closed. */
export function Notes({ info }: { info: Info }) {
  const { t } = useTranslation()
  const days = info.hours.days.map((d) => t(`messages.days.${d}`)).join(', ')
  return (
    <div className='grid gap-1'>
      <p className='flex items-center gap-2 text-sm text-muted-foreground'>
        <Eye className='size-4 shrink-0' aria-hidden /> {t('messages.seen')}
      </p>
      {info.parent && !info.hours.open_now && info.hours.days.length > 0 && (
        <p className='text-sm text-muted-foreground'>
          {t('messages.hoursClosed', {
            days,
            from: info.hours.from,
            to: info.hours.to,
          })}
        </p>
      )}
    </div>
  )
}

/** Conversations between parents and the school (D120, D130–D133). */
export function MessagesPage() {
  const { t } = useTranslation()
  const info = useQuery({
    queryKey: ['messages', 'info'],
    queryFn: messagesApi.info,
  }).data
  const can = useCan()
  const manage = can('messages.manage')
  const [starting, setStarting] = useState(false)
  const canStart =
    info !== undefined && (info.parent || info.office || info.teacher)

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <div className='flex flex-wrap items-start justify-between gap-3'>
          <PageTitle
            title={t('messages.title')}
            description={t('messages.description')}
          />
          {canStart && (
            <Button onClick={() => setStarting(true)}>
              <Plus aria-hidden /> {t('messages.new')}
            </Button>
          )}
        </div>
        {info && <Notes info={info} />}
        {info && (
          <Tabs defaultValue='mine' className='gap-4'>
            <TabsList className='max-w-full justify-start overflow-x-auto'>
              <TabsTrigger value='mine'>{t('messages.tabs.mine')}</TabsTrigger>
              {info.view_all && (
                <TabsTrigger value='all'>{t('messages.tabs.all')}</TabsTrigger>
              )}
              {manage && (
                <TabsTrigger value='settings'>
                  {t('messages.tabs.settings')}
                </TabsTrigger>
              )}
            </TabsList>
            <TabsContent value='mine'>
              <ConversationList all={false} />
            </TabsContent>
            {info.view_all && (
              <TabsContent value='all'>
                <ConversationList all />
              </TabsContent>
            )}
            {manage && (
              <TabsContent value='settings'>
                <SettingsCard />
              </TabsContent>
            )}
          </Tabs>
        )}
        {starting && info && (
          <StartDialog info={info} onClose={() => setStarting(false)} />
        )}
      </Main>
    </>
  )
}

function ConversationList({ all }: { all: boolean }) {
  const { t } = useTranslation()
  const dates = useDates()
  const [page, setPage] = useState(1)
  const list = useQuery({
    queryKey: ['messages', 'list', all, page],
    queryFn: () => messagesApi.list(page, all),
    placeholderData: keepPreviousData,
  }).data

  if (!list) return null
  if (list.data.length === 0)
    return <p className='text-muted-foreground'>{t('messages.none')}</p>

  return (
    <div className='grid gap-3'>
      <ul
        className='grid gap-2'
        aria-label={all ? t('messages.tabs.all') : t('messages.tabs.mine')}
      >
        {list.data.map((c) => (
          <li key={c.id}>
            <Link
              to='/messages/$id'
              params={{ id: c.id }}
              className='grid min-w-0 gap-1 rounded-md border px-3 py-2 hover:bg-accent'
            >
              <span className='flex min-w-0 items-center gap-2'>
                <span className={`truncate ${c.unread ? 'font-semibold' : ''}`}>
                  {c.subject}
                </span>
                {c.unread && <Badge>{t('messages.unread')}</Badge>}
              </span>
              <span className='text-xs break-words text-muted-foreground'>
                {t('messages.between', {
                  parent: c.parent,
                  school: c.school_side,
                })}
                {c.student && ` · ${c.student}`} ·{' '}
                {dates.dateTime(c.last_message_at)}
              </span>
            </Link>
          </li>
        ))}
      </ul>
      {(page > 1 || list.more) && (
        <div className='flex gap-2'>
          <Button
            variant='outline'
            size='sm'
            disabled={page === 1}
            onClick={() => setPage(page - 1)}
          >
            {t('messages.newer')}
          </Button>
          <Button
            variant='outline'
            size='sm'
            disabled={!list.more}
            onClick={() => setPage(page + 1)}
          >
            {t('messages.older')}
          </Button>
        </div>
      )}
    </div>
  )
}

function StartDialog({ info, onClose }: { info: Info; onClose: () => void }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const navigate = useNavigate()
  const [q, setQ] = useState('')
  const contacts = useQuery({
    queryKey: ['messages', 'contacts', info.parent ? '' : q.trim()],
    queryFn: () => messagesApi.contacts(info.parent ? '' : q.trim()),
    enabled: info.parent || q.trim().length >= 2,
  }).data
  const [to, setTo] = useState<Pick<Start, 'to' | 'id'> | null>(
    info.parent ? { to: 'office', id: null } : null
  )
  const [toName, setToName] = useState('')
  const [student, setStudent] = useState<string | null>(null)
  const [subject, setSubject] = useState('')
  const [body, setBody] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    if (!to) {
      setError(t('messages.start.needTo'))
      return
    }
    if (subject.trim() === '' || body.trim() === '') {
      setError(t('messages.start.needText'))
      return
    }
    setBusy(true)
    try {
      const made = await messagesApi.start({
        ...to,
        student,
        subject: subject.trim(),
        body: body.trim(),
      })
      void client.invalidateQueries({ queryKey: ['messages'] })
      onClose()
      void navigate({ to: '/messages/$id', params: { id: made.id } })
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  const teachers = contacts?.teachers ?? []
  const children = contacts?.children ?? []

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-xl'>
        <DialogHeader>
          <DialogTitle>{t('messages.new')}</DialogTitle>
        </DialogHeader>
        <form id='message-form' className='grid gap-4' onSubmit={submit}>
          {info.parent ? (
            <fieldset className='grid gap-2'>
              <legend className='mb-1 text-sm font-medium'>
                {t('messages.start.to')}
              </legend>
              <label className='flex items-center gap-2 text-sm'>
                <input
                  type='radio'
                  name='to'
                  checked={to?.to === 'office'}
                  onChange={() => setTo({ to: 'office', id: null })}
                />
                {t('messages.office')}
              </label>
              {teachers.map((teacher) => (
                <label
                  key={teacher.id}
                  className='flex items-center gap-2 text-sm'
                >
                  <input
                    type='radio'
                    name='to'
                    checked={to?.to === 'teacher' && to.id === teacher.id}
                    onChange={() => {
                      setTo({ to: 'teacher', id: teacher.id })
                      if (student && !teacher.children.includes(student))
                        setStudent(null)
                    }}
                  />
                  {t('messages.start.teacherOf', {
                    name: teacher.name,
                    children: children
                      .filter((c) => teacher.children.includes(c.id))
                      .map((c) => c.name)
                      .join(', '),
                  })}
                </label>
              ))}
              {!info.teachers_on && (
                <p className='text-xs text-muted-foreground'>
                  {t('messages.start.teachersOff')}
                </p>
              )}
            </fieldset>
          ) : (
            <div className='grid gap-1'>
              <Label htmlFor='message-parent'>
                {t('messages.start.parent')}
              </Label>
              <Input
                id='message-parent'
                value={q}
                placeholder={t('messages.start.parentSearch')}
                onChange={(e) => setQ(e.target.value)}
              />
              {to && (
                <p className='text-sm'>
                  {t('messages.start.chosen', { name: toName })}
                </p>
              )}
              {q.trim().length >= 2 && contacts && (
                <ul className='grid gap-1'>
                  {contacts.parents.length === 0 && (
                    <li className='text-sm text-muted-foreground'>
                      {t('messages.start.noParent')}
                    </li>
                  )}
                  {contacts.parents.map((p) => (
                    <li key={p.id}>
                      <Button
                        type='button'
                        variant='ghost'
                        className='h-auto w-full justify-start py-1 text-start whitespace-normal'
                        onClick={() => {
                          setTo({ to: 'parent', id: p.id })
                          setToName(p.name)
                          setQ('')
                        }}
                      >
                        {t('messages.start.parentOf', {
                          name: p.name,
                          children: p.children.join(', '),
                        })}
                      </Button>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          )}
          {info.parent && children.length > 0 && (
            <div className='grid gap-1'>
              <Label htmlFor='message-child'>{t('messages.start.child')}</Label>
              <select
                id='message-child'
                className='h-9 rounded-md border bg-transparent px-3 text-sm'
                value={student ?? ''}
                onChange={(e) =>
                  setStudent(e.target.value === '' ? null : e.target.value)
                }
              >
                <option value=''>{t('messages.start.noChild')}</option>
                {children
                  .filter(
                    (c) =>
                      to?.to !== 'teacher' ||
                      teachers
                        .find((x) => x.id === to.id)
                        ?.children.includes(c.id)
                  )
                  .map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.name}
                    </option>
                  ))}
              </select>
            </div>
          )}
          <div className='grid gap-1'>
            <Label htmlFor='message-subject'>
              {t('messages.start.subject')}
            </Label>
            <Input
              id='message-subject'
              value={subject}
              maxLength={120}
              onChange={(e) => setSubject(e.target.value)}
            />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='message-body'>{t('messages.start.body')}</Label>
            <Textarea
              id='message-body'
              value={body}
              maxLength={2000}
              rows={5}
              onChange={(e) => setBody(e.target.value)}
            />
          </div>
          <p className='text-xs text-muted-foreground'>{t('messages.seen')}</p>
          {error && (
            <p className='text-sm text-destructive' role='alert'>
              {error}
            </p>
          )}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button type='submit' form='message-form' disabled={busy}>
            {t('messages.send')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
