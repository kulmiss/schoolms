import { useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Paperclip, Plus, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useCan, useSchoolFormat } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { SchoolDateField } from '@/components/school-date-field'
import { homeworkApi, type HomeworkItem } from './api'
import { commonSubjects, schoolTomorrow } from './helpers'

const MAX_FILE = 5 * 1024 * 1024
const NO_SUBJECT = 'none'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** Homework: staff post it for their classes and see what was set (D138–D140). */
export function HomeworkPage() {
  const { t } = useTranslation()
  const can = useCan()
  const [posting, setPosting] = useState(false)

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <div className='flex flex-wrap items-start justify-between gap-3'>
          <PageTitle
            title={t('homework.title')}
            description={t('homework.description')}
          />
          <Button onClick={() => setPosting(true)}>
            <Plus aria-hidden /> {t('homework.new')}
          </Button>
        </div>
        {can('homework.manage') && <ReminderSetting />}
        <HomeworkList />
        {posting && <PostDialog onClose={() => setPosting(false)} />}
      </Main>
    </>
  )
}

function HomeworkList() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [pages, setPages] = useState(1)
  const [removing, setRemoving] = useState<string | null>(null)
  const loaded = useQuery({
    queryKey: ['homework', 'list', pages],
    queryFn: async () => {
      const all: HomeworkItem[] = []
      let more = false
      for (let page = 1; page <= pages; page++) {
        const part = await homeworkApi.list(page)
        all.push(...part.data)
        more = part.more
      }
      return { more, data: all }
    },
  }).data

  if (!loaded) return null
  if (loaded.data.length === 0)
    return <p className='text-muted-foreground'>{t('homework.none')}</p>

  return (
    <div className='grid gap-3'>
      <ul className='grid gap-3' aria-label={t('homework.title')}>
        {loaded.data.map((h) => (
          <HomeworkRow
            key={h.id}
            item={h}
            onRemove={h.can_delete ? () => setRemoving(h.id) : undefined}
          />
        ))}
      </ul>
      {loaded.more && (
        <Button
          variant='outline'
          className='w-fit'
          onClick={() => setPages((p) => p + 1)}
        >
          {t('homework.more')}
        </Button>
      )}
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(o) => !o && setRemoving(null)}
        title={t('homework.removeTitle')}
        desc={t('homework.removeDesc')}
        destructive
        confirmText={t('homework.remove')}
        handleConfirm={() => {
          if (!removing) return
          homeworkApi
            .remove(removing)
            .then(() => {
              setRemoving(null)
              toast.success(t('homework.removed'))
              void client.invalidateQueries({ queryKey: ['homework'] })
            })
            .catch((err: unknown) => failed(err, t('app.error')))
        }}
      />
    </div>
  )
}

/** One homework, shared by the staff list and the portal page. */
export function HomeworkRow({
  item,
  onRemove,
  showSection = true,
  overdue = false,
}: {
  item: HomeworkItem
  onRemove?: () => void
  showSection?: boolean
  overdue?: boolean
}) {
  const { t } = useTranslation()
  const dates = useDates()
  const place = [item.subject, showSection ? item.section : null]
    .filter(Boolean)
    .join(' · ')

  return (
    <li className='grid min-w-0 gap-2 rounded-lg border p-3'>
      <div className='flex flex-wrap items-start justify-between gap-x-3 gap-y-1'>
        <div className='min-w-0'>
          <p className='font-medium [overflow-wrap:anywhere]'>{item.title}</p>
          {place && (
            <p className='text-sm [overflow-wrap:anywhere] text-muted-foreground'>
              {place}
            </p>
          )}
        </div>
        <p
          className={
            overdue
              ? 'text-sm font-medium text-muted-foreground'
              : 'text-sm font-medium'
          }
        >
          {overdue
            ? `${t('homework.portal.overdue')} · ${dates.day(item.due_on)}`
            : t('homework.due', { date: dates.day(item.due_on) })}
        </p>
      </div>
      {item.details && (
        <p className='text-sm [overflow-wrap:anywhere] whitespace-pre-line'>
          {item.details}
        </p>
      )}
      <div className='flex flex-wrap items-center gap-x-3 gap-y-2 text-xs text-muted-foreground'>
        <span>{t('homework.setOn', { date: dates.day(item.set_on) })}</span>
        {item.by && <span>{t('homework.by', { name: item.by })}</span>}
        <span className='ms-auto flex flex-wrap gap-2'>
          {item.has_file && (
            <Button
              size='sm'
              variant='outline'
              onClick={() =>
                homeworkApi
                  .file(item.id, item.file_name ?? 'homework')
                  .catch((err: unknown) => failed(err, t('app.error')))
              }
            >
              <Paperclip aria-hidden /> {t('homework.file')}
            </Button>
          )}
          {onRemove && (
            <Button size='sm' variant='outline' onClick={onRemove}>
              <Trash2 aria-hidden /> {t('homework.remove')}
            </Button>
          )}
        </span>
      </div>
    </li>
  )
}

function PostDialog({ onClose }: { onClose: () => void }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const { timezone } = useSchoolFormat()
  const options = useQuery({
    queryKey: ['homework', 'options'],
    queryFn: homeworkApi.options,
  }).data?.sections
  const tomorrow = useMemo(() => schoolTomorrow(timezone), [timezone])
  const [sections, setSections] = useState<string[]>([])
  const [subject, setSubject] = useState<string | null>(null)
  const [title, setTitle] = useState('')
  const [details, setDetails] = useState('')
  const [due, setDue] = useState(tomorrow)
  const [file, setFile] = useState<File | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const common = commonSubjects(options ?? [], sections)
  // The chosen subject while it still fits the classes; otherwise the first in common.
  const effective =
    subject === NO_SUBJECT || common.some((s) => s.id === subject)
      ? (subject ?? NO_SUBJECT)
      : (common[0]?.id ?? NO_SUBJECT)

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    if (sections.length === 0) return setError(t('homework.form.needClass'))
    if (title.trim() === '') return setError(t('homework.form.needTitle'))
    if (due === '') return setError(t('homework.form.needDate'))
    if (file && file.size > MAX_FILE)
      return setError(t('homework.form.fileTooBig'))
    setBusy(true)
    try {
      const made = await homeworkApi.post({
        sections,
        subject: effective === NO_SUBJECT ? null : effective,
        title: title.trim(),
        details: details.trim(),
        due_on: due,
        file,
      })
      toast.success(t('homework.posted', { count: made.count }))
      void client.invalidateQueries({ queryKey: ['homework'] })
      onClose()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-xl'>
        <DialogHeader>
          <DialogTitle>{t('homework.new')}</DialogTitle>
        </DialogHeader>
        <form
          id='homework-form'
          className='grid gap-4'
          onSubmit={(e) => void submit(e)}
        >
          <fieldset className='grid gap-2'>
            <legend className='mb-2 text-sm font-medium'>
              {t('homework.form.classes')}
            </legend>
            {options?.length === 0 && (
              <p className='text-sm text-muted-foreground'>
                {t('homework.form.noClasses')}
              </p>
            )}
            <div className='grid grid-cols-1 gap-2 sm:grid-cols-2'>
              {options?.map((o) => (
                <label
                  key={o.id}
                  className='flex min-w-0 items-center gap-2 text-sm'
                >
                  <Checkbox
                    checked={sections.includes(o.id)}
                    onCheckedChange={(c) =>
                      setSections((list) =>
                        c === true
                          ? [...list, o.id]
                          : list.filter((x) => x !== o.id)
                      )
                    }
                  />
                  <span className='[overflow-wrap:anywhere]'>{o.name}</span>
                </label>
              ))}
            </div>
          </fieldset>
          <div className='grid gap-2'>
            <Label htmlFor='homework-subject'>
              {t('homework.form.subject')}
            </Label>
            <Select value={effective} onValueChange={setSubject}>
              <SelectTrigger id='homework-subject' className='w-full'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {common.map((s) => (
                  <SelectItem key={s.id} value={s.id}>
                    {s.name}
                  </SelectItem>
                ))}
                <SelectItem value={NO_SUBJECT}>
                  {t('homework.noSubject')}
                </SelectItem>
              </SelectContent>
            </Select>
            {sections.length > 1 && common.length === 0 && (
              <p className='text-xs text-muted-foreground'>
                {t('homework.form.noCommonSubject')}
              </p>
            )}
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='homework-title'>{t('homework.form.title')}</Label>
            <Input
              id='homework-title'
              value={title}
              maxLength={120}
              onChange={(e) => setTitle(e.target.value)}
            />
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='homework-details'>
              {t('homework.form.details')}
            </Label>
            <Textarea
              id='homework-details'
              value={details}
              maxLength={3000}
              rows={4}
              onChange={(e) => setDetails(e.target.value)}
            />
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='homework-due'>{t('homework.form.dueOn')}</Label>
            <SchoolDateField id='homework-due' value={due} onChange={setDue} />
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='homework-file'>{t('homework.form.file')}</Label>
            <Input
              id='homework-file'
              type='file'
              accept='application/pdf,image/jpeg,image/png,image/webp'
              onChange={(e) => setFile(e.target.files?.[0] ?? null)}
            />
          </div>
          {error && (
            <p role='alert' className='text-sm text-destructive'>
              {error}
            </p>
          )}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('homework.form.cancel')}
          </Button>
          <Button type='submit' form='homework-form' disabled={busy}>
            {t('homework.form.post')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** The hour of the day-before reminder (D140); for homework.manage. */
function ReminderSetting() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const hour = useQuery({
    queryKey: ['homework', 'settings'],
    queryFn: homeworkApi.settings,
  }).data?.reminder_hour

  if (hour === undefined) return null

  return (
    <section
      aria-label={t('homework.settings.title')}
      className='grid gap-2 rounded-lg border p-3 sm:flex sm:flex-wrap sm:items-center sm:gap-3'
    >
      <Label htmlFor='homework-hour'>{t('homework.settings.hour')}</Label>
      <Select
        value={String(hour)}
        onValueChange={(v) =>
          homeworkApi
            .saveSettings(Number(v))
            .then((saved) => {
              client.setQueryData(['homework', 'settings'], saved)
              toast.success(t('homework.settings.saved'))
            })
            .catch((err: unknown) => failed(err, t('app.error')))
        }
      >
        <SelectTrigger id='homework-hour' className='w-28'>
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          {Array.from({ length: 24 }, (_, h) => (
            <SelectItem key={h} value={String(h)}>
              {`${String(h).padStart(2, '0')}:00`}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
      <p className='text-xs text-muted-foreground'>
        {t('homework.settings.help')}
      </p>
    </section>
  )
}
