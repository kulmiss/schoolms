import { useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { BarChart3, Pencil, Plus, Send, Trash2, X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { zonedParts } from '@/lib/dates'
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
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { SchoolDateField } from '@/components/school-date-field'
import {
  type QuestionKind,
  type SurveyDetail,
  type SurveyQuestion,
  type SurveySummary,
  surveysApi,
} from './api'

const KINDS: QuestionKind[] = ['one', 'many', 'rating', 'text']

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** Surveys for the office: make, send, read the answers (D149–D152). */
export function SurveysPage() {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const [pages, setPages] = useState(1)
  const [editing, setEditing] = useState<string | 'new' | null>(null)
  const [sending, setSending] = useState<string | null>(null)
  const [removing, setRemoving] = useState<string | null>(null)
  const [results, setResults] = useState<SurveySummary | null>(null)
  const loaded = useQuery({
    queryKey: ['surveys', 'list', pages],
    queryFn: async () => {
      const all: SurveySummary[] = []
      let more = false
      for (let page = 1; page <= pages; page++) {
        const part = await surveysApi.list(page)
        all.push(...part.data)
        more = part.more
      }
      return { more, data: all }
    },
  }).data
  const refresh = () =>
    client.invalidateQueries({ queryKey: ['surveys', 'list'] })

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <div className='flex flex-wrap items-start justify-between gap-3'>
          <PageTitle
            title={t('surveys.title')}
            description={t('surveys.description')}
          />
          <Button onClick={() => setEditing('new')}>
            <Plus aria-hidden /> {t('surveys.new')}
          </Button>
        </div>
        {loaded?.data.length === 0 && (
          <p className='text-muted-foreground'>{t('surveys.none')}</p>
        )}
        {loaded && loaded.data.length > 0 && (
          <ul className='grid gap-3' aria-label={t('surveys.title')}>
            {loaded.data.map((s) => (
              <li
                key={s.id}
                className='grid min-w-0 gap-2 rounded-lg border p-3'
              >
                <div className='flex flex-wrap items-start justify-between gap-2'>
                  <p className='font-medium [overflow-wrap:anywhere]'>
                    {s.title}
                  </p>
                  <span className='flex flex-wrap gap-1'>
                    <Badge variant='outline'>
                      {s.anonymous
                        ? t('surveys.anonymous')
                        : t('surveys.withNames')}
                    </Badge>
                    <Badge variant={s.open ? 'default' : 'secondary'}>
                      {s.sent_at === null
                        ? t('surveys.draft')
                        : s.open
                          ? t('surveys.open')
                          : t('surveys.closed')}
                    </Badge>
                  </span>
                </div>
                <p className='text-sm [overflow-wrap:anywhere] text-muted-foreground'>
                  {[
                    t('surveys.to', { list: s.to.join(', ') }),
                    t('surveys.lastDay', { date: dates.day(s.closes_on) }),
                    s.sent_at
                      ? t('surveys.answeredCount', {
                          answered: s.answered,
                          total: s.recipients,
                        })
                      : null,
                  ]
                    .filter(Boolean)
                    .join(' · ')}
                </p>
                <div className='flex flex-wrap gap-2'>
                  {s.sent_at === null ? (
                    <>
                      <Button size='sm' onClick={() => setSending(s.id)}>
                        <Send aria-hidden /> {t('surveys.send')}
                      </Button>
                      <Button
                        size='sm'
                        variant='outline'
                        onClick={() => setEditing(s.id)}
                      >
                        <Pencil aria-hidden /> {t('surveys.edit')}
                      </Button>
                    </>
                  ) : (
                    <Button
                      size='sm'
                      variant='outline'
                      onClick={() => setResults(s)}
                    >
                      <BarChart3 aria-hidden /> {t('surveys.results')}
                    </Button>
                  )}
                  <Button
                    size='sm'
                    variant='outline'
                    onClick={() => setRemoving(s.id)}
                  >
                    <Trash2 aria-hidden /> {t('surveys.remove')}
                  </Button>
                </div>
              </li>
            ))}
          </ul>
        )}
        {loaded?.more && (
          <Button
            variant='outline'
            className='w-fit'
            onClick={() => setPages((p) => p + 1)}
          >
            {t('surveys.more')}
          </Button>
        )}
        {editing && (
          <SurveyDialog
            id={editing === 'new' ? null : editing}
            onClose={(saved) => {
              setEditing(null)
              if (saved) void refresh()
            }}
          />
        )}
        {results && (
          <ResultsDialog survey={results} onClose={() => setResults(null)} />
        )}
        <ConfirmDialog
          open={sending !== null}
          onOpenChange={(o) => !o && setSending(null)}
          title={t('surveys.sendTitle')}
          desc={t('surveys.sendDesc')}
          confirmText={t('surveys.send')}
          handleConfirm={() => {
            if (!sending) return
            surveysApi
              .send(sending)
              .then((r) => {
                setSending(null)
                toast.success(t('surveys.sent', { count: r.sent }))
                void refresh()
              })
              .catch((err: unknown) => {
                setSending(null)
                failed(err, t('app.error'))
              })
          }}
        />
        <ConfirmDialog
          open={removing !== null}
          onOpenChange={(o) => !o && setRemoving(null)}
          title={t('surveys.removeTitle')}
          desc={t('surveys.removeDesc')}
          destructive
          confirmText={t('surveys.remove')}
          handleConfirm={() => {
            if (!removing) return
            surveysApi
              .remove(removing)
              .then(() => {
                setRemoving(null)
                void refresh()
              })
              .catch((err: unknown) => failed(err, t('app.error')))
          }}
        />
      </Main>
    </>
  )
}

function SurveyDialog({
  id,
  onClose,
}: {
  id: string | null
  onClose: (saved: boolean) => void
}) {
  const existing = useQuery({
    queryKey: ['surveys', 'detail', id],
    queryFn: () => surveysApi.show(id ?? ''),
    enabled: id !== null,
  }).data
  if (id !== null && !existing) return null
  return <SurveyForm survey={existing ?? null} onClose={onClose} />
}

function SurveyForm({
  survey,
  onClose,
}: {
  survey: SurveyDetail | null
  onClose: (saved: boolean) => void
}) {
  const { t } = useTranslation()
  const { timezone } = useSchoolFormat()
  const weekAhead = useMemo(() => {
    const p = zonedParts(new Date().toISOString(), timezone)
    return new Date(Date.UTC(p.year, p.month - 1, p.day + 7))
      .toISOString()
      .slice(0, 10)
  }, [timezone])
  const classes = useQuery({
    queryKey: ['surveys', 'options'],
    queryFn: surveysApi.options,
  }).data?.classes
  const [title, setTitle] = useState(survey?.title ?? '')
  const [intro, setIntro] = useState(survey?.intro ?? '')
  const [anonymous, setAnonymous] = useState(survey?.anonymous ?? true)
  const [lastDay, setLastDay] = useState(survey?.closes_on ?? weekAhead)
  const [whole, setWhole] = useState(
    survey?.targets.some((x) => x.kind === 'school') ?? false
  )
  const [picked, setPicked] = useState<string[]>(
    survey?.targets
      .filter((x) => x.id !== null)
      .map((x) => `${x.kind}:${x.id}`) ?? []
  )
  const [questions, setQuestions] = useState<SurveyQuestion[]>(
    survey?.questions ?? [
      { kind: 'one', text: '', choices: ['', ''], required: true },
    ]
  )
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const toggle = (key: string, on: boolean) =>
    setPicked((list) => (on ? [...list, key] : list.filter((x) => x !== key)))
  const edit = (i: number, change: Partial<SurveyQuestion>) =>
    setQuestions((list) =>
      list.map((q, j) => (j === i ? { ...q, ...change } : q))
    )

  const save = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    if (title.trim() === '') return setError(t('surveys.form.needTitle'))
    if (!whole && picked.length === 0)
      return setError(t('surveys.form.needTarget'))
    if (lastDay === '') return setError(t('surveys.form.needDay'))
    const input = {
      title: title.trim(),
      intro: intro.trim(),
      anonymous,
      closes_on: lastDay,
      targets: whole
        ? [{ kind: 'school' as const, id: null }]
        : picked.map((p) => {
            const [kind, ref] = p.split(':') as ['class' | 'section', string]
            return { kind, id: ref }
          }),
      questions: questions.map((q) => ({
        kind: q.kind,
        text: q.text.trim(),
        choices:
          q.kind === 'one' || q.kind === 'many'
            ? (q.choices ?? []).map((c) => c.trim()).filter(Boolean)
            : null,
        required: q.required,
      })),
    }
    setBusy(true)
    try {
      if (survey) await surveysApi.save(survey.id, input)
      else await surveysApi.create(input)
      toast.success(t('surveys.form.saved'))
      onClose(true)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose(false)}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-2xl'>
        <DialogHeader>
          <DialogTitle>{survey ? survey.title : t('surveys.new')}</DialogTitle>
        </DialogHeader>
        <form
          id='survey-form'
          className='grid gap-4'
          onSubmit={(e) => void save(e)}
        >
          <div className='grid gap-2'>
            <Label htmlFor='survey-title'>{t('surveys.form.title')}</Label>
            <Input
              id='survey-title'
              value={title}
              maxLength={120}
              onChange={(e) => setTitle(e.target.value)}
            />
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='survey-intro'>{t('surveys.form.intro')}</Label>
            <Textarea
              id='survey-intro'
              value={intro}
              maxLength={2000}
              rows={2}
              onChange={(e) => setIntro(e.target.value)}
            />
          </div>
          <label className='flex items-center gap-3 text-sm'>
            <Switch
              checked={anonymous}
              onCheckedChange={setAnonymous}
              aria-label={t('surveys.form.anonymous')}
            />
            {t('surveys.form.anonymous')}
          </label>
          <div className='grid gap-2'>
            <Label htmlFor='survey-day'>{t('surveys.form.lastDay')}</Label>
            <SchoolDateField
              id='survey-day'
              value={lastDay}
              onChange={setLastDay}
            />
          </div>
          <fieldset className='grid gap-2'>
            <legend className='mb-2 text-sm font-medium'>
              {t('surveys.form.who')}
            </legend>
            <label className='flex items-center gap-2 text-sm'>
              <Checkbox
                checked={whole}
                onCheckedChange={(c) => setWhole(c === true)}
              />
              {t('surveys.form.whole')}
            </label>
            {!whole &&
              classes?.map((c) => (
                <div key={c.id} className='grid gap-1'>
                  <label className='flex items-center gap-2 text-sm font-medium'>
                    <Checkbox
                      checked={picked.includes(`class:${c.id}`)}
                      onCheckedChange={(on) =>
                        toggle(`class:${c.id}`, on === true)
                      }
                    />
                    {c.name}
                  </label>
                  {!picked.includes(`class:${c.id}`) && (
                    <div className='flex flex-wrap gap-x-4 gap-y-1 ps-6'>
                      {c.sections.map((s) => (
                        <label
                          key={s.id}
                          className='flex items-center gap-2 text-sm'
                        >
                          <Checkbox
                            checked={picked.includes(`section:${s.id}`)}
                            onCheckedChange={(on) =>
                              toggle(`section:${s.id}`, on === true)
                            }
                          />
                          {s.name}
                        </label>
                      ))}
                    </div>
                  )}
                </div>
              ))}
          </fieldset>
          <fieldset className='grid gap-3'>
            <legend className='mb-2 text-sm font-medium'>
              {t('surveys.form.questions')}
            </legend>
            {questions.map((q, i) => (
              <div key={i} className='grid min-w-0 gap-2 rounded-md border p-3'>
                <div className='flex items-center justify-between gap-2'>
                  <span className='text-sm font-medium'>
                    {t('surveys.form.question', { n: i + 1 })}
                  </span>
                  {questions.length > 1 && (
                    <Button
                      type='button'
                      size='icon'
                      variant='ghost'
                      aria-label={t('surveys.form.remove', { n: i + 1 })}
                      onClick={() =>
                        setQuestions((list) => list.filter((_, j) => j !== i))
                      }
                    >
                      <X aria-hidden />
                    </Button>
                  )}
                </div>
                <Select
                  value={q.kind}
                  onValueChange={(k) =>
                    edit(i, {
                      kind: k as QuestionKind,
                      choices:
                        k === 'one' || k === 'many'
                          ? (q.choices ?? ['', ''])
                          : null,
                    })
                  }
                >
                  <SelectTrigger
                    className='w-full'
                    aria-label={t('surveys.form.kind', { n: i + 1 })}
                  >
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {KINDS.map((k) => (
                      <SelectItem key={k} value={k}>
                        {t(`surveys.kinds.${k}`)}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                <Input
                  aria-label={t('surveys.form.text', { n: i + 1 })}
                  value={q.text}
                  maxLength={500}
                  onChange={(e) => edit(i, { text: e.target.value })}
                />
                {(q.kind === 'one' || q.kind === 'many') && (
                  <Textarea
                    aria-label={t('surveys.form.choices', { n: i + 1 })}
                    rows={3}
                    value={(q.choices ?? []).join('\n')}
                    onChange={(e) =>
                      edit(i, { choices: e.target.value.split('\n') })
                    }
                  />
                )}
                <label className='flex items-center gap-2 text-sm'>
                  <Checkbox
                    checked={q.required}
                    onCheckedChange={(c) => edit(i, { required: c === true })}
                  />
                  {t('surveys.form.required')}
                </label>
              </div>
            ))}
            {questions.length < 30 && (
              <Button
                type='button'
                variant='outline'
                size='sm'
                className='w-fit'
                onClick={() =>
                  setQuestions((list) => [
                    ...list,
                    {
                      kind: 'rating',
                      text: '',
                      choices: null,
                      required: false,
                    },
                  ])
                }
              >
                <Plus aria-hidden /> {t('surveys.form.add')}
              </Button>
            )}
          </fieldset>
          {error && (
            <p role='alert' className='text-sm text-destructive'>
              {error}
            </p>
          )}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={() => onClose(false)}>
            {t('surveys.form.cancel')}
          </Button>
          <Button type='submit' form='survey-form' disabled={busy}>
            {t('surveys.form.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function ResultsDialog({
  survey,
  onClose,
}: {
  survey: SurveySummary
  onClose: () => void
}) {
  const { t } = useTranslation()
  const totals = useQuery({
    queryKey: ['surveys', 'results', survey.id],
    queryFn: () => surveysApi.results(survey.id),
  }).data

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-2xl'>
        <DialogHeader>
          <DialogTitle>
            {t('surveys.results')} · {survey.title}
          </DialogTitle>
        </DialogHeader>
        {totals && (
          <div className='grid gap-4'>
            <p className='text-sm text-muted-foreground'>
              {t('surveys.answeredCount', {
                answered: totals.answered,
                total: totals.recipients,
              })}
            </p>
            {totals.answered === 0 && (
              <p className='text-muted-foreground'>
                {t('surveys.totals.none')}
              </p>
            )}
            {totals.answered > 0 &&
              totals.questions.map((q) => (
                <section key={q.id} className='grid gap-2' aria-label={q.text}>
                  <h3 className='font-medium [overflow-wrap:anywhere]'>
                    {q.text}
                  </h3>
                  {q.choices && (
                    <ul className='grid gap-1 text-sm'>
                      {q.choices.map((c) => (
                        <li key={c.text} className='grid gap-1'>
                          <span className='flex justify-between gap-2'>
                            <span className='[overflow-wrap:anywhere]'>
                              {c.text}
                            </span>
                            <span className='tabular-nums'>{c.count}</span>
                          </span>
                          <span
                            className='h-1.5 rounded-full bg-muted'
                            aria-hidden
                          >
                            <span
                              className='block h-1.5 rounded-full bg-primary'
                              style={{
                                width: `${totals.answered === 0 ? 0 : (c.count / totals.answered) * 100}%`,
                              }}
                            />
                          </span>
                        </li>
                      ))}
                    </ul>
                  )}
                  {q.kind === 'rating' && q.average != null && (
                    <p className='text-sm'>
                      {t('surveys.totals.average', { value: q.average })}
                    </p>
                  )}
                  {q.texts && (
                    <ul className='grid gap-1 text-sm'>
                      {q.texts.map((text, i) => (
                        <li
                          key={i}
                          className='rounded-md bg-muted px-2 py-1 [overflow-wrap:anywhere] whitespace-pre-line'
                        >
                          {text}
                        </li>
                      ))}
                    </ul>
                  )}
                </section>
              ))}
            {totals.responses && totals.responses.length > 0 && (
              <section className='grid gap-1 text-sm'>
                <h3 className='font-medium'>{t('surveys.totals.names')}</h3>
                <ul className='grid gap-1'>
                  {totals.responses.map((r, i) => (
                    <li key={i}>{r.name}</li>
                  ))}
                </ul>
              </section>
            )}
          </div>
        )}
      </DialogContent>
    </Dialog>
  )
}
