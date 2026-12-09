import { useState } from 'react'
import {
  keepPreviousData,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'
import { Download } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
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
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { SchoolDateField } from '@/components/school-date-field'
import { type Child, type ParentRequestRow, requestsApi } from './api'

const STATUS = {
  waiting: 'secondary',
  approved: 'default',
  refused: 'destructive',
} as const

function What({ row }: { row: ParentRequestRow }) {
  const { t } = useTranslation()
  const dates = useDates()
  if (row.kind === 'letter')
    return <>{t('portal.requests.letterOf', { letter: row.letter ?? '' })}</>
  return (
    <>
      {row.from === row.to || row.to === null
        ? t('portal.requests.absenceOn', { day: dates.day(row.from ?? '') })
        : t('portal.requests.absenceFrom', {
            from: dates.day(row.from ?? ''),
            to: dates.day(row.to),
          })}
    </>
  )
}

/** On the portal page: my requests and "Ask the school" (D134, D136). */
export function MyRequests({ kids }: { kids: Child[] }) {
  const { t } = useTranslation()
  const [asking, setAsking] = useState(false)
  const mine = useQuery({
    queryKey: ['portal', 'requests', 'mine'],
    queryFn: requestsApi.mine,
  }).data?.data

  if (kids.length === 0) return null

  return (
    <section className='grid gap-3' aria-label={t('portal.requests.title')}>
      <div className='flex flex-wrap items-center justify-between gap-2'>
        <h2 className='font-medium'>{t('portal.requests.title')}</h2>
        <Button variant='outline' onClick={() => setAsking(true)}>
          {t('portal.requests.ask')}
        </Button>
      </div>
      {mine && mine.length > 0 && (
        <ul className='grid gap-2'>
          {mine.map((r) => (
            <li
              key={r.id}
              className='flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm'
            >
              <span className='min-w-0 break-words'>
                {r.student.name} · <What row={r} />
                {r.note && (
                  <span className='block text-muted-foreground'>
                    {t('portal.requests.answer', { note: r.note })}
                  </span>
                )}
              </span>
              <span className='flex items-center gap-2'>
                <Badge variant={STATUS[r.status]}>
                  {t(`portal.requests.status.${r.status}`)}
                </Badge>
                {r.has_letter && (
                  <Button
                    size='sm'
                    variant='outline'
                    onClick={() =>
                      void requestsApi
                        .letter(r.id, `${r.letter ?? 'letter'}.pdf`)
                        .catch(() => toast.error(t('app.error')))
                    }
                  >
                    <Download aria-hidden /> {t('portal.requests.download')}
                  </Button>
                )}
              </span>
            </li>
          ))}
        </ul>
      )}
      {asking && <AskDialog kids={kids} onClose={() => setAsking(false)} />}
    </section>
  )
}

function AskDialog({ kids, onClose }: { kids: Child[]; onClose: () => void }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const letters =
    useQuery({
      queryKey: ['portal', 'requests', 'options'],
      queryFn: requestsApi.options,
    }).data?.letters ?? []
  const [student, setStudent] = useState(kids[0]?.id ?? '')
  const [kind, setKind] = useState<'absence' | 'letter'>('absence')
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [template, setTemplate] = useState('')
  const [reason, setReason] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    if (reason.trim() === '') {
      setError(t('portal.requests.needReason'))
      return
    }
    setBusy(true)
    try {
      await requestsApi.ask({
        student,
        kind,
        from: kind === 'absence' && from !== '' ? from : null,
        to: kind === 'absence' && to !== '' ? to : null,
        reason: reason.trim(),
        template: kind === 'letter' && template !== '' ? template : null,
      })
      toast.success(t('portal.requests.sent'))
      void client.invalidateQueries({ queryKey: ['portal', 'requests'] })
      onClose()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-lg'>
        <DialogHeader>
          <DialogTitle>{t('portal.requests.ask')}</DialogTitle>
        </DialogHeader>
        <form id='ask-form' className='grid gap-4' onSubmit={submit}>
          {kids.length > 1 && (
            <div className='grid gap-1'>
              <Label htmlFor='ask-child'>{t('portal.requests.child')}</Label>
              <select
                id='ask-child'
                className='h-9 rounded-md border bg-transparent px-3 text-sm'
                value={student}
                onChange={(e) => setStudent(e.target.value)}
              >
                {kids.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
            </div>
          )}
          <fieldset className='grid gap-2'>
            <legend className='mb-1 text-sm font-medium'>
              {t('portal.requests.what')}
            </legend>
            <label className='flex items-center gap-2 text-sm'>
              <input
                type='radio'
                name='kind'
                checked={kind === 'absence'}
                onChange={() => setKind('absence')}
              />
              {t('portal.requests.absence')}
            </label>
            {letters.length > 0 && (
              <label className='flex items-center gap-2 text-sm'>
                <input
                  type='radio'
                  name='kind'
                  checked={kind === 'letter'}
                  onChange={() => setKind('letter')}
                />
                {t('portal.requests.letter')}
              </label>
            )}
          </fieldset>
          {kind === 'absence' ? (
            <div className='flex flex-wrap gap-3'>
              <div className='grid gap-1'>
                <Label htmlFor='ask-from'>{t('portal.requests.from')}</Label>
                <SchoolDateField
                  id='ask-from'
                  value={from}
                  onChange={setFrom}
                />
              </div>
              <div className='grid gap-1'>
                <Label htmlFor='ask-to'>{t('portal.requests.to')}</Label>
                <SchoolDateField id='ask-to' value={to} onChange={setTo} />
              </div>
            </div>
          ) : (
            <div className='grid gap-1'>
              <Label htmlFor='ask-letter'>{t('portal.requests.type')}</Label>
              <select
                id='ask-letter'
                className='h-9 rounded-md border bg-transparent px-3 text-sm'
                value={template}
                onChange={(e) => setTemplate(e.target.value)}
              >
                <option value=''>{t('portal.requests.choose')}</option>
                {letters.map((l) => (
                  <option key={l.id} value={l.id}>
                    {l.name}
                  </option>
                ))}
              </select>
            </div>
          )}
          <div className='grid gap-1'>
            <Label htmlFor='ask-reason'>{t('portal.requests.reason')}</Label>
            <Textarea
              id='ask-reason'
              value={reason}
              maxLength={500}
              rows={3}
              onChange={(e) => setReason(e.target.value)}
            />
          </div>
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
          <Button type='submit' form='ask-form' disabled={busy}>
            {t('portal.requests.send')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** /portal/requests — the office answers parent requests. */
export function RequestsInbox() {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const [all, setAll] = useState(false)
  const [page, setPage] = useState(1)
  const [notes, setNotes] = useState<Record<string, string>>({})
  const list = useQuery({
    queryKey: ['portal', 'requests', 'inbox', all, page],
    queryFn: () => requestsApi.inbox(all, page),
    placeholderData: keepPreviousData,
  }).data

  const decide = (id: string, approve: boolean) =>
    requestsApi
      .decide(id, approve, notes[id] ?? '')
      .then(() => {
        toast.success(t('portal.requests.answered'))
        void client.invalidateQueries({ queryKey: ['portal', 'requests'] })
      })
      .catch((e: unknown) =>
        toast.error(e instanceof ApiError ? e.message : t('app.error'))
      )

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('portal.requests.inboxTitle')}
          description={t('portal.requests.inboxHelp')}
        />
        <label className='flex w-fit items-center gap-2 text-sm'>
          <Switch
            checked={all}
            onCheckedChange={(on) => {
              setAll(on)
              setPage(1)
            }}
            aria-label={t('portal.requests.showAll')}
          />
          {t('portal.requests.showAll')}
        </label>
        {list && list.data.length === 0 && (
          <p className='text-muted-foreground'>{t('portal.requests.none')}</p>
        )}
        <ul
          className='grid max-w-3xl gap-3'
          aria-label={t('portal.requests.inboxTitle')}
        >
          {list?.data.map((r) => (
            <li key={r.id} className='grid min-w-0 gap-2 rounded-lg border p-3'>
              <div className='flex flex-wrap items-center justify-between gap-2'>
                <span className='font-medium break-words'>
                  {r.student.name} · <What row={r} />
                </span>
                <Badge variant={STATUS[r.status]}>
                  {t(`portal.requests.status.${r.status}`)}
                </Badge>
              </div>
              <p className='text-sm break-words text-muted-foreground'>
                {t('portal.requests.byOn', {
                  parent: r.parent,
                  when: dates.dateTime(r.asked_at),
                })}
              </p>
              <p className='text-sm break-words whitespace-pre-wrap'>
                {r.reason}
              </p>
              {r.status === 'waiting' ? (
                <div className='flex flex-wrap items-end gap-2'>
                  <div className='grid min-w-48 flex-1 gap-1'>
                    <Label htmlFor={`note-${r.id}`}>
                      {t('portal.requests.note')}
                    </Label>
                    <Input
                      id={`note-${r.id}`}
                      value={notes[r.id] ?? ''}
                      maxLength={255}
                      onChange={(e) =>
                        setNotes((n) => ({ ...n, [r.id]: e.target.value }))
                      }
                    />
                  </div>
                  <Button onClick={() => void decide(r.id, true)}>
                    {r.kind === 'letter'
                      ? t('portal.requests.issue')
                      : t('portal.requests.approve')}
                  </Button>
                  <Button
                    variant='outline'
                    onClick={() => void decide(r.id, false)}
                  >
                    {t('portal.requests.refuse')}
                  </Button>
                </div>
              ) : (
                r.note && (
                  <p className='text-sm'>
                    {t('portal.requests.answer', { note: r.note })}
                  </p>
                )
              )}
            </li>
          ))}
        </ul>
        {list && (page > 1 || list.more) && (
          <div className='flex gap-2'>
            <Button
              variant='outline'
              size='sm'
              disabled={page === 1}
              onClick={() => setPage(page - 1)}
            >
              {t('portal.requests.newer')}
            </Button>
            <Button
              variant='outline'
              size='sm'
              disabled={!list.more}
              onClick={() => setPage(page + 1)}
            >
              {t('portal.requests.older')}
            </Button>
          </div>
        )}
      </Main>
    </>
  )
}
