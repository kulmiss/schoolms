import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from '@tanstack/react-router'
import { Page as PortalPage } from '@/modules/portal/pages'
import { useTranslation } from 'react-i18next'
import { ApiError } from '@/lib/api'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Label } from '@/components/ui/label'
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'
import { Textarea } from '@/components/ui/textarea'
import { type SurveyForm, surveysApi } from './api'

/** /portal/surveys — the surveys sent to this parent. */
export function ParentSurveysPage() {
  const { t } = useTranslation()
  const dates = useDates()
  const list = useQuery({
    queryKey: ['surveys', 'mine'],
    queryFn: surveysApi.mine,
  }).data?.data

  return (
    <PortalPage title={t('surveys.parent.page')}>
      {list?.length === 0 && (
        <p className='text-muted-foreground'>{t('surveys.parent.empty')}</p>
      )}
      {list && list.length > 0 && (
        <ul className='grid gap-3' aria-label={t('surveys.parent.page')}>
          {list.map((s) => (
            <li key={s.id} className='grid min-w-0 gap-2 rounded-lg border p-3'>
              <div className='flex flex-wrap items-start justify-between gap-2'>
                <p className='font-medium [overflow-wrap:anywhere]'>
                  {s.title}
                </p>
                {s.answered ? (
                  <Badge variant='secondary'>{t('surveys.parent.done')}</Badge>
                ) : !s.open ? (
                  <Badge variant='secondary'>
                    {t('surveys.parent.closedNote')}
                  </Badge>
                ) : null}
              </div>
              <p className='text-sm text-muted-foreground'>
                {t('surveys.lastDay', { date: dates.day(s.closes_on) })}
              </p>
              {s.open && !s.answered && (
                <Button asChild className='w-fit'>
                  <Link to='/portal/surveys/$id' params={{ id: s.id }}>
                    {t('surveys.parent.answer')}
                  </Link>
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
    </PortalPage>
  )
}

/** /portal/surveys/:id — a parent answers, once (D151). */
export function AnswerPage() {
  const { id } = useParams({ from: '/_authenticated/portal/surveys/$id' })
  const { t } = useTranslation()
  const form = useQuery({
    queryKey: ['surveys', 'form', id],
    queryFn: () => surveysApi.form(id),
  }).data

  return (
    <PortalPage title={form?.title ?? t('surveys.parent.page')}>
      {form && <Answering form={form} />}
    </PortalPage>
  )
}

function Answering({ form }: { form: SurveyForm }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [answers, setAnswers] = useState<Record<number, unknown>>({})
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const set = (q: number, v: unknown) => setAnswers((a) => ({ ...a, [q]: v }))

  if (form.answered)
    return <p className='font-medium'>{t('surveys.parent.done')}</p>
  if (!form.open)
    return (
      <p className='text-muted-foreground'>{t('surveys.parent.closedNote')}</p>
    )

  const send = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    setBusy(true)
    try {
      await surveysApi.answer(form.id, answers)
      await client.invalidateQueries({ queryKey: ['surveys'] })
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <form className='grid max-w-2xl gap-4' onSubmit={(e) => void send(e)}>
      {form.intro && (
        <p className='[overflow-wrap:anywhere] whitespace-pre-line'>
          {form.intro}
        </p>
      )}
      <p className='text-sm text-muted-foreground'>
        {form.anonymous
          ? t('surveys.parent.anonymousNote')
          : t('surveys.parent.namedNote')}
      </p>
      {form.questions.map((q) => (
        <fieldset
          key={q.id}
          className='grid min-w-0 gap-2 rounded-lg border p-3'
        >
          <legend className='px-1 font-medium [overflow-wrap:anywhere]'>
            {q.text}
            {q.required && <span aria-hidden> *</span>}
          </legend>
          {q.kind === 'one' && (
            <RadioGroup
              aria-label={q.text}
              value={answers[q.id] === undefined ? '' : String(answers[q.id])}
              onValueChange={(v) => set(q.id, Number(v))}
              className='grid gap-2'
            >
              {(q.choices ?? []).map((c, i) => (
                <div key={i} className='flex items-center gap-2'>
                  <RadioGroupItem id={`s-${q.id}-${i}`} value={String(i)} />
                  <Label
                    htmlFor={`s-${q.id}-${i}`}
                    className='font-normal [overflow-wrap:anywhere]'
                  >
                    {c}
                  </Label>
                </div>
              ))}
            </RadioGroup>
          )}
          {q.kind === 'many' &&
            (q.choices ?? []).map((c, i) => {
              const chosen = (answers[q.id] as number[] | undefined) ?? []
              return (
                <label key={i} className='flex items-center gap-2 text-sm'>
                  <Checkbox
                    checked={chosen.includes(i)}
                    onCheckedChange={(on) =>
                      set(
                        q.id,
                        on === true
                          ? [...chosen, i].sort((a, b) => a - b)
                          : chosen.filter((x) => x !== i)
                      )
                    }
                  />
                  <span className='[overflow-wrap:anywhere]'>{c}</span>
                </label>
              )
            })}
          {q.kind === 'rating' && (
            <RadioGroup
              aria-label={q.text}
              value={answers[q.id] === undefined ? '' : String(answers[q.id])}
              onValueChange={(v) => set(q.id, Number(v))}
              className='flex flex-wrap gap-3'
            >
              {[1, 2, 3, 4, 5].map((n) => (
                <div key={n} className='flex items-center gap-1'>
                  <RadioGroupItem
                    id={`s-${q.id}-${n}`}
                    value={String(n)}
                    aria-label={t('surveys.parent.rate', { n })}
                  />
                  <Label
                    htmlFor={`s-${q.id}-${n}`}
                    className='font-normal'
                    aria-hidden
                  >
                    {n}
                  </Label>
                </div>
              ))}
            </RadioGroup>
          )}
          {q.kind === 'text' && (
            <Textarea
              aria-label={q.text}
              maxLength={2000}
              rows={3}
              value={
                typeof answers[q.id] === 'string'
                  ? (answers[q.id] as string)
                  : ''
              }
              onChange={(e) => set(q.id, e.target.value)}
            />
          )}
        </fieldset>
      ))}
      <p className='text-xs text-muted-foreground'>
        {t('surveys.parent.required')}
      </p>
      {error && (
        <p role='alert' className='text-sm text-destructive'>
          {error}
        </p>
      )}
      <Button type='submit' className='w-fit' disabled={busy}>
        {t('surveys.parent.send')}
      </Button>
    </form>
  )
}
