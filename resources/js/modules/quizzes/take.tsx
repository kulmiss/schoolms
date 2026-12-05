import { useCallback, useEffect, useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useParams, useRouter } from '@tanstack/react-router'
import { ArrowLeft, Check, X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { type Attempt, type AttemptQuestion, quizzesApi } from './api'
import { answerText, clock } from './helpers'

type SaveState = 'idle' | 'saving' | 'saved' | 'failed'

/** /quizzes/take/:id — the student answers; afterwards the score (and the answers once it closes). */
export function TakePage() {
  const { id } = useParams({ from: '/_authenticated/quizzes/take/$id' })
  const { t } = useTranslation()
  const router = useRouter()
  const client = useQueryClient()
  const attempt = useQuery({
    queryKey: ['quizzes', 'attempt', id],
    queryFn: () => quizzesApi.attempt(id),
  }).data
  const set = (a: Attempt) => client.setQueryData(['quizzes', 'attempt', id], a)

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4'>
        <Button
          variant='link'
          className='w-fit px-0 text-muted-foreground'
          onClick={() => router.history.back()}
        >
          <ArrowLeft aria-hidden /> {t('quizzes.take.back')}
        </Button>
        {attempt && (
          <>
            <div>
              <h1 className='text-2xl font-semibold [overflow-wrap:anywhere]'>
                {attempt.quiz.title}
              </h1>
              {attempt.quiz.subject && (
                <p className='text-muted-foreground'>{attempt.quiz.subject}</p>
              )}
            </div>
            {attempt.finished || !attempt.own ? (
              <Result attempt={attempt} />
            ) : (
              <Answering attempt={attempt} onDone={set} />
            )}
          </>
        )}
      </Main>
    </>
  )
}

function Answering({
  attempt,
  onDone,
}: {
  attempt: Attempt
  onDone: (a: Attempt) => void
}) {
  const { t } = useTranslation()
  const [answers, setAnswers] = useState<Record<number, unknown>>(() =>
    Object.fromEntries(
      attempt.questions
        .filter((q) => q.given !== null)
        .map((q) => [q.id, q.given])
    )
  )
  const [saving, setSaving] = useState<SaveState>('idle')
  const [left, setLeft] = useState(false)
  const [confirming, setConfirming] = useState(false)
  // Server time minus this device's time, so a wrong device clock does not change the timer.
  const [offset] = useState(() => Date.parse(attempt.now) - Date.now())
  const remaining = useCallback(
    () => (Date.parse(attempt.due_at) - (Date.now() + offset)) / 1000,
    [attempt.due_at, offset]
  )
  const [seconds, setSeconds] = useState(remaining)
  const timers = useRef<Record<number, ReturnType<typeof setTimeout>>>({})
  const handedIn = useRef(false)

  const handIn = useCallback(async () => {
    if (handedIn.current) return
    handedIn.current = true
    Object.values(timers.current).forEach(clearTimeout)
    try {
      onDone(await quizzesApi.submit(attempt.id))
    } catch (err) {
      handedIn.current = false
      toast.error(err instanceof ApiError ? err.message : t('app.error'))
    }
  }, [attempt.id, onDone, t])

  useEffect(() => {
    const tick = setInterval(() => {
      const rest = remaining()
      setSeconds(rest)
      if (rest <= 0) {
        toast.info(t('quizzes.take.timeUp'))
        void handIn()
      }
    }, 1000)
    return () => clearInterval(tick)
  }, [handIn, remaining, t])

  // Leaving the page is counted for the teacher (D144); the timer keeps running.
  useEffect(() => {
    const onHide = () => {
      if (document.visibilityState === 'hidden' && !handedIn.current) {
        setLeft(true)
        void quizzesApi.left(attempt.id).catch(() => undefined)
      }
    }
    document.addEventListener('visibilitychange', onHide)
    return () => document.removeEventListener('visibilitychange', onHide)
  }, [attempt.id])

  const send = (item: number, value: unknown) => {
    setSaving('saving')
    quizzesApi
      .answer(attempt.id, { [item]: value })
      .then(() => setSaving('saved'))
      .catch(() => setSaving('failed'))
  }

  const change = (item: number, value: unknown, typed: boolean) => {
    setAnswers((a) => ({ ...a, [item]: value }))
    clearTimeout(timers.current[item])
    if (typed) timers.current[item] = setTimeout(() => send(item, value), 600)
    else send(item, value)
  }

  return (
    <div className='grid gap-4'>
      <div
        className='sticky top-16 z-10 flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-background p-3'
        role='status'
      >
        <span className='font-medium tabular-nums'>
          {t('quizzes.take.timeLeft', { time: clock(seconds) })}
        </span>
        <span className='text-sm text-muted-foreground'>
          {saving === 'saving' && t('quizzes.take.saving')}
          {saving === 'saved' && t('quizzes.take.saved')}
          {saving === 'failed' && (
            <span className='text-destructive'>
              {t('quizzes.take.notSaved')}
            </span>
          )}
        </span>
      </div>
      {left && (
        <Alert>
          <AlertDescription>{t('quizzes.take.leftWarning')}</AlertDescription>
        </Alert>
      )}
      {attempt.quiz.instructions && (
        <p className='[overflow-wrap:anywhere] whitespace-pre-line'>
          {attempt.quiz.instructions}
        </p>
      )}
      <ol className='grid gap-4'>
        {attempt.questions.map((q, i) => (
          <li key={q.id} className='grid min-w-0 gap-3 rounded-lg border p-3'>
            <p className='font-medium [overflow-wrap:anywhere] whitespace-pre-line'>
              {i + 1}. {q.text}{' '}
              <span className='text-sm font-normal text-muted-foreground'>
                ({t('quizzes.points', { count: q.points })})
              </span>
            </p>
            <AnswerField
              question={q}
              value={answers[q.id]}
              onChange={(v, typed) => change(q.id, v, typed)}
            />
          </li>
        ))}
      </ol>
      <Button className='w-fit' onClick={() => setConfirming(true)}>
        {t('quizzes.take.submit')}
      </Button>
      <ConfirmDialog
        open={confirming}
        onOpenChange={setConfirming}
        title={t('quizzes.take.submitTitle')}
        desc={t('quizzes.take.submitDesc')}
        confirmText={t('quizzes.take.submit')}
        handleConfirm={() => {
          setConfirming(false)
          // Wait for typed answers still on their way, then hand in.
          const pending = Object.entries(timers.current)
          pending.forEach(([, timer]) => clearTimeout(timer))
          Promise.all(
            pending.map(([item]) =>
              quizzesApi
                .answer(attempt.id, { [Number(item)]: answers[Number(item)] })
                .catch(() => undefined)
            )
          ).then(() => void handIn())
        }}
      />
    </div>
  )
}

function AnswerField({
  question,
  value,
  onChange,
}: {
  question: AttemptQuestion
  value: unknown
  onChange: (value: unknown, typed: boolean) => void
}) {
  const { t } = useTranslation()
  const name = `q-${question.id}`

  if (question.kind === 'choice' || question.kind === 'truefalse') {
    const choices =
      question.kind === 'choice'
        ? question.choices.map((c) => ({ key: String(c.value), text: c.text }))
        : [
            { key: 'true', text: t('quizzes.true') },
            { key: 'false', text: t('quizzes.false') },
          ]
    return (
      <RadioGroup
        aria-label={question.text}
        value={value === undefined || value === null ? '' : String(value)}
        onValueChange={(v) =>
          onChange(question.kind === 'choice' ? Number(v) : v === 'true', false)
        }
        className='grid gap-2'
      >
        {choices.map((c) => (
          <div key={c.key} className='flex items-center gap-2'>
            <RadioGroupItem id={`${name}-${c.key}`} value={c.key} />
            <Label
              htmlFor={`${name}-${c.key}`}
              className='font-normal [overflow-wrap:anywhere]'
            >
              {c.text}
            </Label>
          </div>
        ))}
      </RadioGroup>
    )
  }

  return (
    <Input
      aria-label={question.text}
      placeholder={t('quizzes.take.answerPlaceholder')}
      inputMode={question.kind === 'number' ? 'decimal' : 'text'}
      maxLength={200}
      value={typeof value === 'string' ? value : ''}
      onChange={(e) => onChange(e.target.value, true)}
    />
  )
}

function Result({ attempt }: { attempt: Attempt }) {
  const { t } = useTranslation()
  const shown = (q: AttemptQuestion, v: unknown) =>
    v === null || v === undefined || v === ''
      ? t('quizzes.take.noAnswer')
      : q.kind === 'choice'
        ? (q.choices.find((c) => c.value === v)?.text ?? '')
        : q.kind === 'truefalse'
          ? v === true
            ? t('quizzes.true')
            : t('quizzes.false')
          : String(v)

  return (
    <div className='grid gap-4'>
      {attempt.finished && (
        <p className='text-lg font-semibold'>
          {t('quizzes.take.score', {
            score: attempt.score,
            total: attempt.total,
          })}
        </p>
      )}
      {!attempt.answers_shown && (
        <p className='text-muted-foreground'>
          {t('quizzes.take.answersLater')}
        </p>
      )}
      {attempt.answers_shown && (
        <ol className='grid gap-3'>
          {attempt.questions.map((q, i) => (
            <li key={q.id} className='grid min-w-0 gap-1 rounded-lg border p-3'>
              <p className='font-medium [overflow-wrap:anywhere] whitespace-pre-line'>
                {i + 1}. {q.text}
              </p>
              <p className='flex items-center gap-1 text-sm'>
                {q.right ? (
                  <Check className='size-4' aria-hidden />
                ) : (
                  <X className='size-4' aria-hidden />
                )}
                {q.right ? t('quizzes.take.right') : t('quizzes.take.wrong')}
              </p>
              <p className='text-sm [overflow-wrap:anywhere]'>
                {t('quizzes.take.yourAnswer', { answer: shown(q, q.given) })}
              </p>
              {!q.right && (
                <p className='text-sm [overflow-wrap:anywhere] text-muted-foreground'>
                  {t('quizzes.take.rightAnswer', {
                    answer: answerText(
                      {
                        kind: q.kind,
                        choices: q.choices
                          .slice()
                          .sort((a, b) => a.value - b.value)
                          .map((c) => c.text),
                        answer: q.answer,
                      },
                      t
                    ),
                  })}
                </p>
              )}
            </li>
          ))}
        </ol>
      )}
    </div>
  )
}
