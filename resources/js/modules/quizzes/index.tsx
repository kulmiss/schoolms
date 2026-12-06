import { useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { BarChart3, Plus, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useSchoolFormat } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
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
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Textarea } from '@/components/ui/textarea'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { SchoolDateField } from '@/components/school-date-field'
import { type Option, type QuizSummary, quizzesApi } from './api'
import { BankTab } from './bank'
import { answerText, localStamp, nextDay } from './helpers'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** Quizzes for staff: the quizzes they set and the question bank (D121). */
export function QuizzesPage() {
  const { t } = useTranslation()
  const [making, setMaking] = useState(false)
  const options = useQuery({
    queryKey: ['quizzes', 'options'],
    queryFn: quizzesApi.options,
  }).data?.sections

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <div className='flex flex-wrap items-start justify-between gap-3'>
          <PageTitle
            title={t('quizzes.title')}
            description={t('quizzes.description')}
          />
          <Button onClick={() => setMaking(true)}>
            <Plus aria-hidden /> {t('quizzes.new')}
          </Button>
        </div>
        <Tabs defaultValue='quizzes' className='gap-4'>
          <TabsList className='max-w-full justify-start overflow-x-auto'>
            <TabsTrigger value='quizzes'>
              {t('quizzes.tabs.quizzes')}
            </TabsTrigger>
            <TabsTrigger value='bank'>{t('quizzes.tabs.bank')}</TabsTrigger>
          </TabsList>
          <TabsContent value='quizzes'>
            <QuizList />
          </TabsContent>
          <TabsContent value='bank'>
            {options && <BankTab options={options} />}
          </TabsContent>
        </Tabs>
        {making && options && (
          <QuizDialog options={options} onClose={() => setMaking(false)} />
        )}
      </Main>
    </>
  )
}

function QuizList() {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const [pages, setPages] = useState(1)
  const [results, setResults] = useState<QuizSummary | null>(null)
  const [removing, setRemoving] = useState<string | null>(null)
  const loaded = useQuery({
    queryKey: ['quizzes', 'list', pages],
    queryFn: async () => {
      const all: QuizSummary[] = []
      let more = false
      for (let page = 1; page <= pages; page++) {
        const part = await quizzesApi.list(page)
        all.push(...part.data)
        more = part.more
      }
      return { more, data: all }
    },
  }).data

  if (!loaded) return null
  if (loaded.data.length === 0)
    return <p className='text-muted-foreground'>{t('quizzes.none')}</p>

  return (
    <div className='grid gap-3'>
      <ul className='grid gap-3' aria-label={t('quizzes.tabs.quizzes')}>
        {loaded.data.map((q) => (
          <li key={q.id} className='grid min-w-0 gap-2 rounded-lg border p-3'>
            <div className='flex flex-wrap items-start justify-between gap-2'>
              <div className='min-w-0'>
                <p className='font-medium [overflow-wrap:anywhere]'>
                  {q.title}
                </p>
                <p className='text-sm [overflow-wrap:anywhere] text-muted-foreground'>
                  {[q.subject, q.sections.join(', ')]
                    .filter(Boolean)
                    .join(' · ')}
                </p>
              </div>
              <Badge variant={q.state === 'open' ? 'default' : 'secondary'}>
                {t(`quizzes.state.${q.state}`)}
              </Badge>
            </div>
            <p className='text-sm'>
              {t('quizzes.window', {
                from: dates.dateTime(q.opens_at),
                to: dates.dateTime(q.closes_at),
              })}
            </p>
            <p className='text-xs text-muted-foreground'>
              {t('quizzes.facts', {
                questions: q.questions,
                tries: q.attempts,
                time:
                  q.minutes === null
                    ? t('quizzes.noLimit')
                    : t('quizzes.minutes', { count: q.minutes }),
              })}
            </p>
            <div className='flex flex-wrap gap-2'>
              <Button size='sm' variant='outline' onClick={() => setResults(q)}>
                <BarChart3 aria-hidden /> {t('quizzes.results')}
              </Button>
              {q.can_manage && (
                <Button
                  size='sm'
                  variant='outline'
                  onClick={() => setRemoving(q.id)}
                >
                  <Trash2 aria-hidden /> {t('quizzes.remove')}
                </Button>
              )}
            </div>
          </li>
        ))}
      </ul>
      {loaded.more && (
        <Button
          variant='outline'
          className='w-fit'
          onClick={() => setPages((p) => p + 1)}
        >
          {t('quizzes.more')}
        </Button>
      )}
      {results && (
        <ResultsDialog quiz={results} onClose={() => setResults(null)} />
      )}
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(o) => !o && setRemoving(null)}
        title={t('quizzes.removeTitle')}
        desc={t('quizzes.removeDesc')}
        destructive
        confirmText={t('quizzes.remove')}
        handleConfirm={() => {
          if (!removing) return
          quizzesApi
            .remove(removing)
            .then(() => {
              setRemoving(null)
              toast.success(t('quizzes.removed'))
              void client.invalidateQueries({ queryKey: ['quizzes', 'list'] })
            })
            .catch((err: unknown) => failed(err, t('app.error')))
        }}
      />
    </div>
  )
}

function ResultsDialog({
  quiz,
  onClose,
}: {
  quiz: QuizSummary
  onClose: () => void
}) {
  const { t } = useTranslation()
  const data = useQuery({
    queryKey: ['quizzes', 'results', quiz.id],
    queryFn: () => quizzesApi.results(quiz.id),
  }).data

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-2xl'>
        <DialogHeader>
          <DialogTitle>
            {t('quizzes.results')} · {quiz.title}
          </DialogTitle>
        </DialogHeader>
        {data?.data.length === 0 && (
          <p className='text-muted-foreground'>
            {t('quizzes.resultsTable.none')}
          </p>
        )}
        {data && data.data.length > 0 && (
          <div className='overflow-x-auto'>
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{t('quizzes.resultsTable.name')}</TableHead>
                  <TableHead className='text-end'>
                    {t('quizzes.resultsTable.tries')}
                  </TableHead>
                  <TableHead className='text-end'>
                    {t('quizzes.resultsTable.best')}
                  </TableHead>
                  <TableHead className='text-end'>
                    {t('quizzes.resultsTable.left')}
                  </TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {data.data.map((r) => (
                  <TableRow key={r.student}>
                    <TableCell>
                      {r.name}
                      {r.running && (
                        <Badge variant='secondary' className='ms-2'>
                          {t('quizzes.resultsTable.running')}
                        </Badge>
                      )}
                    </TableCell>
                    <TableCell className='text-end tabular-nums'>
                      {r.tries}
                    </TableCell>
                    <TableCell className='text-end tabular-nums'>
                      {r.best === null ? '—' : `${r.best} / ${data.total}`}
                    </TableCell>
                    <TableCell className='text-end tabular-nums'>
                      {r.tab_leaves}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        )}
      </DialogContent>
    </Dialog>
  )
}

function QuizDialog({
  options,
  onClose,
}: {
  options: Option[]
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const { timezone } = useSchoolFormat()
  const now = useMemo(() => localStamp(timezone, new Date()), [timezone])
  const [sections, setSections] = useState<string[]>([])
  const [subject, setSubject] = useState<string | null>(null)
  const [title, setTitle] = useState('')
  const [instructions, setInstructions] = useState('')
  const [opensDay, setOpensDay] = useState(now.day)
  const [opensTime, setOpensTime] = useState(now.time)
  const [closesDay, setClosesDay] = useState(nextDay(now.day))
  const [closesTime, setClosesTime] = useState('18:00')
  const [minutes, setMinutes] = useState('20')
  const [attempts, setAttempts] = useState('1')
  const [shuffle, setShuffle] = useState(true)
  const [questions, setQuestions] = useState<string[]>([])
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const picked = options.filter((o) => sections.includes(o.id))
  const common = (picked[0]?.subjects ?? []).filter((s) =>
    picked.every((o) => o.subjects.some((x) => x.id === s.id))
  )
  const chosen = common.some((s) => s.id === subject)
    ? subject
    : (common[0]?.id ?? null)
  const bank = useQuery({
    queryKey: ['quizzes', 'bank', chosen],
    queryFn: () => quizzesApi.bank(chosen ?? ''),
    enabled: chosen !== null,
  }).data?.data
  const inBank = questions.filter((id) => bank?.some((q) => q.id === id))

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    if (sections.length === 0) return setError(t('quizzes.form.needClass'))
    if (chosen === null) return setError(t('quizzes.form.needSubject'))
    if (title.trim() === '') return setError(t('quizzes.form.needTitle'))
    if (!opensDay || !closesDay || !opensTime || !closesTime)
      return setError(t('quizzes.form.needTimes'))
    if (inBank.length === 0) return setError(t('quizzes.form.needQuestions'))
    setBusy(true)
    try {
      await quizzesApi.create({
        sections,
        subject: chosen,
        title: title.trim(),
        instructions: instructions.trim(),
        opens_at: `${opensDay} ${opensTime}`,
        closes_at: `${closesDay} ${closesTime}`,
        minutes: minutes === '' ? null : Number(minutes),
        attempts: Number(attempts),
        shuffle,
        // In the bank's order.
        questions: (bank ?? [])
          .filter((q) => inBank.includes(q.id))
          .map((q) => q.id),
      })
      toast.success(t('quizzes.form.made'))
      void client.invalidateQueries({ queryKey: ['quizzes', 'list'] })
      onClose()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-2xl'>
        <DialogHeader>
          <DialogTitle>{t('quizzes.new')}</DialogTitle>
        </DialogHeader>
        <form
          id='quiz-form'
          className='grid gap-4'
          onSubmit={(e) => void submit(e)}
        >
          <fieldset className='grid gap-2'>
            <legend className='mb-2 text-sm font-medium'>
              {t('quizzes.form.classes')}
            </legend>
            {options.length === 0 && (
              <p className='text-sm text-muted-foreground'>
                {t('quizzes.form.noClasses')}
              </p>
            )}
            <div className='grid grid-cols-1 gap-2 sm:grid-cols-2'>
              {options.map((o) => (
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
            <Label htmlFor='quiz-subject'>{t('quizzes.form.subject')}</Label>
            <Select
              value={chosen ?? ''}
              onValueChange={setSubject}
              disabled={common.length === 0}
            >
              <SelectTrigger id='quiz-subject' className='w-full'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {common.map((s) => (
                  <SelectItem key={s.id} value={s.id}>
                    {s.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='quiz-title'>{t('quizzes.form.title')}</Label>
            <Input
              id='quiz-title'
              value={title}
              maxLength={120}
              onChange={(e) => setTitle(e.target.value)}
            />
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='quiz-instructions'>
              {t('quizzes.form.instructions')}
            </Label>
            <Textarea
              id='quiz-instructions'
              value={instructions}
              maxLength={2000}
              rows={2}
              onChange={(e) => setInstructions(e.target.value)}
            />
          </div>
          {(
            [
              ['opens', opensDay, setOpensDay, opensTime, setOpensTime],
              ['closes', closesDay, setClosesDay, closesTime, setClosesTime],
            ] as const
          ).map(([key, day, setDay, time, setTime]) => (
            <div key={key} className='grid gap-2'>
              <Label htmlFor={`quiz-${key}`}>{t(`quizzes.form.${key}`)}</Label>
              <div className='grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_7rem]'>
                <SchoolDateField
                  id={`quiz-${key}`}
                  value={day}
                  onChange={setDay}
                />
                <Input
                  type='time'
                  aria-label={`${t(`quizzes.form.${key}`)} · ${t('quizzes.form.time')}`}
                  value={time}
                  onChange={(e) => setTime(e.target.value)}
                />
              </div>
            </div>
          ))}
          <div className='grid grid-cols-1 gap-4 sm:grid-cols-2'>
            <div className='grid gap-2'>
              <Label htmlFor='quiz-minutes'>{t('quizzes.form.minutes')}</Label>
              <Input
                id='quiz-minutes'
                inputMode='numeric'
                value={minutes}
                onChange={(e) => setMinutes(e.target.value.replace(/\D/g, ''))}
              />
            </div>
            <div className='grid gap-2'>
              <Label htmlFor='quiz-attempts'>
                {t('quizzes.form.attempts')}
              </Label>
              <Select value={attempts} onValueChange={setAttempts}>
                <SelectTrigger id='quiz-attempts' className='w-full'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {['1', '2', '3', '4', '5'].map((n) => (
                    <SelectItem key={n} value={n}>
                      {n}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          </div>
          <label className='flex items-center gap-2 text-sm'>
            <Checkbox
              checked={shuffle}
              onCheckedChange={(c) => setShuffle(c === true)}
            />
            {t('quizzes.form.shuffle')}
          </label>
          {chosen && (
            <fieldset className='grid gap-2'>
              <legend className='mb-2 text-sm font-medium'>
                {t('quizzes.form.questions', { count: inBank.length })}
              </legend>
              {bank?.length === 0 && (
                <p className='text-sm text-muted-foreground'>
                  {t('quizzes.form.noQuestions')}
                </p>
              )}
              {bank?.map((q) => (
                <label
                  key={q.id}
                  className='flex min-w-0 items-start gap-2 text-sm'
                >
                  <Checkbox
                    className='mt-0.5'
                    checked={inBank.includes(q.id)}
                    onCheckedChange={(c) =>
                      setQuestions((list) =>
                        c === true
                          ? [...list, q.id]
                          : list.filter((x) => x !== q.id)
                      )
                    }
                  />
                  <span className='min-w-0 [overflow-wrap:anywhere]'>
                    {q.text}
                    <span className='block text-xs text-muted-foreground'>
                      {t(`quizzes.kinds.${q.kind}`)} ·{' '}
                      {t('quizzes.points', { count: q.points })} ·{' '}
                      {answerText(q, t)}
                    </span>
                  </span>
                </label>
              ))}
            </fieldset>
          )}
          {error && (
            <p role='alert' className='text-sm text-destructive'>
              {error}
            </p>
          )}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('quizzes.form.cancel')}
          </Button>
          <Button type='submit' form='quiz-form' disabled={busy}>
            {t('quizzes.form.set')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
