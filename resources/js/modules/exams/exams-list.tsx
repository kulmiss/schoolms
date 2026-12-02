import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useCan } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { cn } from '@/lib/utils'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import {
  Dialog,
  DialogContent,
  DialogDescription,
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
import { SchoolDateField } from '@/components/school-date-field'
import {
  type Exam,
  type ExamDetail,
  type ExamInput,
  examsApi,
  fieldErrors,
  type Setup,
} from './api'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** The term that contains today, else the first term of the year. */
function defaultTerm(setup: Setup, yearId: string): string {
  const year = setup.years.find((y) => y.id === yearId)
  const today = new Date().toISOString().slice(0, 10)
  return (
    year?.terms.find((t) => t.starts_on <= today && today <= t.ends_on)?.id ??
    year?.terms[0]?.id ??
    ''
  )
}

export function ExamsList({ setup }: { setup: Setup }) {
  const { t } = useTranslation()
  const can = useCan()
  const dates = useDates()
  const client = useQueryClient()
  const manage = can('exams.manage')
  const firstYear =
    setup.years.find((y) => y.is_current)?.id ?? setup.years[0]?.id ?? ''
  const [year, setYear] = useState(firstYear)
  const [term, setTerm] = useState(() => defaultTerm(setup, firstYear))
  const [editing, setEditing] = useState<Exam | 'new' | null>(null)
  const [opened, setOpened] = useState<string | null>(null)
  const [deleting, setDeleting] = useState<Exam | null>(null)
  const chosenYear = setup.years.find((y) => y.id === year)
  const list = useQuery({
    queryKey: ['exams', 'list', term],
    queryFn: () => examsApi.list(term),
    enabled: term !== '',
  })

  if (setup.years.length === 0)
    return <p className='text-muted-foreground'>{t('exams.noYears')}</p>

  const readOnly = !manage || chosenYear?.archived === true

  return (
    <div className='grid gap-4'>
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='exams-year'>{t('exams.year')}</Label>
          <Select
            value={year}
            onValueChange={(v) => {
              setYear(v)
              setTerm(defaultTerm(setup, v))
            }}
          >
            <SelectTrigger id='exams-year' className='w-40'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {setup.years.map((y) => (
                <SelectItem key={y.id} value={y.id}>
                  {y.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='exams-term'>{t('exams.term')}</Label>
          <Select value={term} onValueChange={setTerm}>
            <SelectTrigger id='exams-term' className='w-40'>
              <SelectValue placeholder={t('exams.chooseTerm')} />
            </SelectTrigger>
            <SelectContent>
              {chosenYear?.terms.map((tm) => (
                <SelectItem key={tm.id} value={tm.id}>
                  {tm.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        {!readOnly && term !== '' && (
          <Button
            onClick={() => setEditing('new')}
            disabled={setup.types.length === 0}
          >
            {t('exams.add')}
          </Button>
        )}
      </div>
      {!readOnly && setup.types.length === 0 && (
        <p className='text-sm text-muted-foreground'>{t('exams.needType')}</p>
      )}
      {chosenYear?.terms.length === 0 && (
        <p className='text-muted-foreground'>{t('exams.noTerms')}</p>
      )}

      {list.data && list.data.weights.length > 0 && (
        <Card>
          <CardHeader>
            <CardTitle>
              <h2>{t('exams.weights.title')}</h2>
            </CardTitle>
          </CardHeader>
          <CardContent className='grid gap-2'>
            <p className='text-sm text-muted-foreground'>
              {t('exams.weights.help')}
            </p>
            <ul className='flex flex-wrap gap-2'>
              {list.data.weights.map((w) => {
                const full = Math.abs(w.weight - 100) < 0.001
                return (
                  <li key={w.class.id}>
                    <Badge
                      variant={full ? 'secondary' : 'destructive'}
                      title={
                        full
                          ? undefined
                          : t('exams.weights.notFull', { weight: w.weight })
                      }
                    >
                      {w.class.name}: {w.weight}%
                    </Badge>
                  </li>
                )
              })}
            </ul>
          </CardContent>
        </Card>
      )}

      {list.data && list.data.data.length === 0 && (
        <p className='text-muted-foreground'>{t('exams.empty')}</p>
      )}
      <ul className='grid gap-3'>
        {list.data?.data.map((exam) => (
          <li key={exam.id} className='rounded-md border p-3'>
            <div className='flex flex-wrap items-start justify-between gap-2'>
              <div className='min-w-0'>
                <div className='flex flex-wrap items-center gap-2'>
                  <h3 className='font-medium'>{exam.name}</h3>
                  <Badge variant='outline'>{exam.type?.code}</Badge>
                  <Badge
                    variant={exam.status === 'open' ? 'default' : 'secondary'}
                  >
                    {t(`exams.status.${exam.status}`)}
                  </Badge>
                </div>
                <p className='text-sm text-muted-foreground'>
                  {t('exams.weightOfTerm', { weight: exam.weight })}
                  {exam.starts_on &&
                    exam.ends_on &&
                    ` · ${dates.day(exam.starts_on)} – ${dates.day(exam.ends_on)}`}
                </p>
                <p className='text-sm text-muted-foreground'>
                  {exam.classes.map((c) => c.name).join(', ')} ·{' '}
                  {t('exams.subjectsCount', { count: exam.subjects_count })}
                </p>
              </div>
              <div className='flex gap-1'>
                <Button
                  variant='outline'
                  size='sm'
                  onClick={() => setOpened(exam.id)}
                >
                  {t('exams.subjects')}
                </Button>
                {!readOnly && exam.status !== 'published' && (
                  <>
                    <Button
                      variant='ghost'
                      size='icon'
                      aria-label={t('exams.edit', { name: exam.name })}
                      onClick={() => setEditing(exam)}
                    >
                      <Pencil />
                    </Button>
                    <Button
                      variant='ghost'
                      size='icon'
                      aria-label={t('exams.delete', { name: exam.name })}
                      onClick={() => setDeleting(exam)}
                    >
                      <Trash2 />
                    </Button>
                  </>
                )}
              </div>
            </div>
          </li>
        ))}
      </ul>

      {editing !== null && (
        <ExamDialog
          setup={setup}
          term={term}
          exam={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
        />
      )}
      {opened !== null && (
        <ExamSubjects
          id={opened}
          readOnly={readOnly}
          onClose={() => setOpened(null)}
        />
      )}
      <AlertDialog
        open={deleting !== null}
        onOpenChange={(o) => !o && setDeleting(null)}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>
              {t('exams.delete', { name: deleting?.name ?? '' })}
            </AlertDialogTitle>
            <AlertDialogDescription>
              {t('exams.deleteHelp')}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>{t('app.cancel')}</AlertDialogCancel>
            <AlertDialogAction
              onClick={() => {
                const exam = deleting
                setDeleting(null)
                if (exam)
                  void examsApi
                    .remove(exam.id)
                    .then(() => {
                      toast.success(t('exams.deleted'))
                      return client.invalidateQueries({ queryKey: ['exams'] })
                    })
                    .catch((e: unknown) => failed(e, t('app.error')))
              }}
            >
              {t('app.delete')}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}

function ExamDialog({
  setup,
  term,
  exam,
  onClose,
}: {
  setup: Setup
  term: string
  exam: Exam | null
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [form, setForm] = useState<ExamInput>({
    type: exam?.type?.id ?? setup.types[0]?.id ?? '',
    name: exam?.name ?? '',
    weight: exam?.weight ?? 0,
    classes: exam?.classes.map((c) => c.id) ?? [],
    starts_on: exam?.starts_on ?? null,
    ends_on: exam?.ends_on ?? null,
  })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const set = <K extends keyof ExamInput>(key: K, value: ExamInput[K]) =>
    setForm((f) => ({ ...f, [key]: value }))

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    try {
      if (exam) await examsApi.update(exam.id, form)
      else await examsApi.create(term, form)
      toast.success(t('exams.saved'))
      await client.invalidateQueries({ queryKey: ['exams'] })
      onClose()
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0)
        setErrors(fieldErrors(err.errors))
      else failed(err, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  const error = (key: string) =>
    errors[key] ? (
      <p className='text-sm text-destructive' role='alert'>
        {errors[key]}
      </p>
    ) : null

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-lg'>
        <DialogHeader>
          <DialogTitle>
            {exam ? t('exams.edit', { name: exam.name }) : t('exams.add')}
          </DialogTitle>
          <DialogDescription>{t('exams.formHelp')}</DialogDescription>
        </DialogHeader>
        <form id='exam-form' className='grid gap-3' onSubmit={save}>
          <div className='grid gap-1'>
            <Label htmlFor='exam-name'>{t('exams.name')}</Label>
            <Input
              id='exam-name'
              value={form.name}
              maxLength={80}
              aria-invalid={!!errors.name}
              onChange={(e) => set('name', e.target.value)}
            />
            {error('name')}
          </div>
          <div className='grid grid-cols-2 gap-3'>
            <div className='grid gap-1'>
              <Label htmlFor='exam-type'>{t('exams.type')}</Label>
              <Select value={form.type} onValueChange={(v) => set('type', v)}>
                <SelectTrigger id='exam-type'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {setup.types.map((ty) => (
                    <SelectItem key={ty.id} value={ty.id}>
                      {ty.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {error('type')}
            </div>
            <div className='grid gap-1'>
              <Label htmlFor='exam-weight'>{t('exams.weight')}</Label>
              <Input
                id='exam-weight'
                type='number'
                inputMode='decimal'
                min={0.01}
                max={100}
                step={0.01}
                value={form.weight || ''}
                aria-invalid={!!errors.weight}
                onChange={(e) => set('weight', Number(e.target.value))}
              />
              {error('weight')}
            </div>
          </div>
          <fieldset className='grid gap-2'>
            <legend className='mb-1 text-sm font-medium'>
              {t('exams.classes')}
            </legend>
            <div className='grid grid-cols-2 gap-2 sm:grid-cols-3'>
              {setup.classes.map((c) => (
                <label key={c.id} className='flex items-center gap-2 text-sm'>
                  <Checkbox
                    checked={form.classes.includes(c.id)}
                    onCheckedChange={(on) =>
                      set(
                        'classes',
                        on === true
                          ? [...form.classes, c.id]
                          : form.classes.filter((id) => id !== c.id)
                      )
                    }
                  />
                  {c.name}
                </label>
              ))}
            </div>
            {error('classes')}
          </fieldset>
          <div className='grid gap-3 sm:grid-cols-2'>
            <div className='grid gap-1'>
              <Label htmlFor='exam-from'>{t('exams.from')}</Label>
              <SchoolDateField
                id='exam-from'
                value={form.starts_on ?? ''}
                invalid={!!errors.starts_on}
                onChange={(v) => set('starts_on', v === '' ? null : v)}
              />
              {error('starts_on')}
            </div>
            <div className='grid gap-1'>
              <Label htmlFor='exam-to'>{t('exams.to')}</Label>
              <SchoolDateField
                id='exam-to'
                value={form.ends_on ?? ''}
                invalid={!!errors.ends_on}
                onChange={(v) => set('ends_on', v === '' ? null : v)}
              />
              {error('ends_on')}
            </div>
          </div>
          {error('term')}
          {error('exam')}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button type='submit' form='exam-form' disabled={busy}>
            {t('app.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function ExamSubjects({
  id,
  readOnly,
  onClose,
}: {
  id: string
  readOnly: boolean
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const exam = useQuery({
    queryKey: ['exams', 'detail', id],
    queryFn: () => examsApi.show(id),
  })
  const editable = !readOnly && exam.data?.status !== 'published'

  const refresh = (detail: ExamDetail) => {
    client.setQueryData(['exams', 'detail', id], detail)
    return client.invalidateQueries({ queryKey: ['exams', 'list'] })
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-2xl'>
        <DialogHeader>
          <DialogTitle>{exam.data?.name ?? t('exams.subjects')}</DialogTitle>
          <DialogDescription>{t('exams.subjectsHelp')}</DialogDescription>
        </DialogHeader>
        <div className='grid gap-4'>
          {exam.data?.groups.map((g) => (
            <section key={g.class.id} className='grid gap-2'>
              <h3 className='font-medium'>
                {g.class.name}{' '}
                <span className='text-sm font-normal text-muted-foreground'>
                  {g.scale.name}
                </span>
              </h3>
              {g.subjects.length === 0 && (
                <p className='text-sm text-muted-foreground'>
                  {t('exams.noSubjects')}
                </p>
              )}
              <ul className='grid gap-1'>
                {g.subjects.map((s) => (
                  <li
                    key={s.id}
                    className='flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2'
                  >
                    <span>
                      {s.subject.name}{' '}
                      <span className='text-xs text-muted-foreground'>
                        {s.subject.code}
                      </span>
                    </span>
                    <span className='flex items-center gap-2'>
                      {g.scale.kind === 'words' ? (
                        <span className='text-sm text-muted-foreground'>
                          {t('exams.wordsOnly')}
                        </span>
                      ) : editable ? (
                        <MaxMarks
                          label={t('exams.maxFor', { name: s.subject.name })}
                          value={s.max_marks}
                          onSave={(max) =>
                            examsApi
                              .setMaxMarks(id, s.id, max)
                              .then(refresh)
                              .catch((e: unknown) => failed(e, t('app.error')))
                          }
                        />
                      ) : (
                        <span className='text-sm'>
                          {t('exams.outOf', { max: s.max_marks })}
                        </span>
                      )}
                      {editable && (
                        <Button
                          variant='ghost'
                          size='icon'
                          aria-label={t('exams.removeSubject', {
                            name: s.subject.name,
                          })}
                          onClick={() =>
                            void examsApi
                              .removeSubject(id, s.id)
                              .then(refresh)
                              .catch((e: unknown) => failed(e, t('app.error')))
                          }
                        >
                          <Trash2 />
                        </Button>
                      )}
                    </span>
                  </li>
                ))}
              </ul>
            </section>
          ))}
        </div>
      </DialogContent>
    </Dialog>
  )
}

/** Maximum marks of one subject: saved when the field loses focus. */
function MaxMarks({
  label,
  value,
  onSave,
}: {
  label: string
  value: number
  onSave: (max: number) => Promise<unknown>
}) {
  const [text, setText] = useState(String(value))
  const number = Number(text)
  const valid = Number.isInteger(number) && number >= 1 && number <= 1000
  return (
    <Input
      aria-label={label}
      type='number'
      inputMode='numeric'
      min={1}
      max={1000}
      className={cn('h-8 w-20', !valid && 'border-destructive')}
      aria-invalid={!valid}
      value={text}
      onChange={(e) => setText(e.target.value)}
      onBlur={() => {
        if (valid && number !== value) void onSave(number)
      }}
    />
  )
}
