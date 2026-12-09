import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Trash2, X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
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
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { ConfirmDialog } from '@/components/confirm-dialog'
import {
  type Kind,
  type NewQuestion,
  type Option,
  type Question,
  quizzesApi,
} from './api'
import { answerText, subjectsOf } from './helpers'

const KINDS: Kind[] = ['choice', 'truefalse', 'short', 'number']

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

export function BankTab({ options }: { options: Option[] }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const subjects = subjectsOf(options)
  const [subject, setSubject] = useState<string>('')
  const [editing, setEditing] = useState<Question | 'new' | null>(null)
  const [removing, setRemoving] = useState<string | null>(null)
  const chosen = subjects.some((s) => s.id === subject)
    ? subject
    : (subjects[0]?.id ?? '')
  const list = useQuery({
    queryKey: ['quizzes', 'bank', chosen],
    queryFn: () => quizzesApi.bank(chosen),
    enabled: chosen !== '',
  }).data?.data
  const refresh = () =>
    client.invalidateQueries({ queryKey: ['quizzes', 'bank'] })

  if (subjects.length === 0)
    return (
      <p className='text-muted-foreground'>{t('quizzes.form.noClasses')}</p>
    )

  return (
    <div className='grid gap-4'>
      <div className='flex flex-wrap items-end justify-between gap-3'>
        <div className='grid gap-2'>
          <Label htmlFor='bank-subject'>{t('quizzes.bank.subject')}</Label>
          <Select value={chosen} onValueChange={setSubject}>
            <SelectTrigger id='bank-subject' className='w-56 max-w-full'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {subjects.map((s) => (
                <SelectItem key={s.id} value={s.id}>
                  {s.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <Button onClick={() => setEditing('new')}>
          <Plus aria-hidden /> {t('quizzes.bank.add')}
        </Button>
      </div>
      {list?.length === 0 && (
        <p className='text-muted-foreground'>{t('quizzes.bank.empty')}</p>
      )}
      {list && list.length > 0 && (
        <ol className='grid gap-2' aria-label={t('quizzes.tabs.bank')}>
          {list.map((q) => (
            <li key={q.id} className='grid min-w-0 gap-1 rounded-lg border p-3'>
              <p className='font-medium [overflow-wrap:anywhere] whitespace-pre-line'>
                {q.text}
              </p>
              <p className='text-sm [overflow-wrap:anywhere] text-muted-foreground'>
                {t(`quizzes.kinds.${q.kind}`)} ·{' '}
                {t('quizzes.points', { count: q.points })} ·{' '}
                {t('quizzes.bank.answer', { answer: answerText(q, t) })}
              </p>
              {q.can_edit && (
                <div className='flex flex-wrap gap-2'>
                  <Button
                    size='sm'
                    variant='outline'
                    onClick={() => setEditing(q)}
                  >
                    <Pencil aria-hidden /> {t('quizzes.bank.edit')}
                  </Button>
                  <Button
                    size='sm'
                    variant='outline'
                    onClick={() => setRemoving(q.id)}
                  >
                    <Trash2 aria-hidden /> {t('quizzes.bank.remove')}
                  </Button>
                </div>
              )}
            </li>
          ))}
        </ol>
      )}
      {editing && (
        <QuestionDialog
          subject={chosen}
          question={editing === 'new' ? null : editing}
          onClose={(saved) => {
            setEditing(null)
            if (saved) void refresh()
          }}
        />
      )}
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(o) => !o && setRemoving(null)}
        title={t('quizzes.bank.removeTitle')}
        desc={t('quizzes.bank.removeDesc')}
        destructive
        confirmText={t('quizzes.bank.remove')}
        handleConfirm={() => {
          if (!removing) return
          quizzesApi
            .removeQuestion(removing)
            .then(() => {
              setRemoving(null)
              void refresh()
            })
            .catch((err: unknown) => failed(err, t('app.error')))
        }}
      />
    </div>
  )
}

function QuestionDialog({
  subject,
  question,
  onClose,
}: {
  subject: string
  question: Question | null
  onClose: (saved: boolean) => void
}) {
  const { t } = useTranslation()
  const [kind, setKind] = useState<Kind>(question?.kind ?? 'choice')
  const [text, setText] = useState(question?.text ?? '')
  const [points, setPoints] = useState(String(question?.points ?? 1))
  const [choices, setChoices] = useState<string[]>(
    question?.kind === 'choice' ? (question.choices ?? []) : ['', '']
  )
  const [correct, setCorrect] = useState(
    question?.kind === 'choice' ? Number(question.answer) : 0
  )
  const [isTrue, setIsTrue] = useState(
    question?.kind === 'truefalse' ? question.answer === true : true
  )
  const [accepted, setAccepted] = useState(
    question?.kind === 'short' ? (question.answer as string[]).join('\n') : ''
  )
  const num =
    question?.kind === 'number'
      ? (question.answer as { value: number; range: number })
      : null
  const [value, setValue] = useState(num ? String(num.value) : '')
  const [range, setRange] = useState(num ? String(num.range) : '0')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const body = (): NewQuestion => {
    const base = { kind, text: text.trim(), points: Number(points) }
    if (kind === 'choice') return { ...base, choices, correct }
    if (kind === 'truefalse') return { ...base, is_true: isTrue }
    if (kind === 'short')
      return {
        ...base,
        accepted: accepted
          .split('\n')
          .map((a) => a.trim())
          .filter(Boolean),
      }
    return { ...base, value, range }
  }

  const save = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    setBusy(true)
    try {
      if (question) await quizzesApi.saveQuestion(question.id, body())
      else await quizzesApi.addQuestion({ ...body(), subject })
      toast.success(t('quizzes.question.saved'))
      onClose(true)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose(false)}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-xl'>
        <DialogHeader>
          <DialogTitle>{t('quizzes.question.title')}</DialogTitle>
        </DialogHeader>
        <form
          id='question-form'
          className='grid gap-4'
          onSubmit={(e) => void save(e)}
        >
          <div className='grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1fr)_7rem]'>
            <div className='grid gap-2'>
              <Label htmlFor='question-kind'>
                {t('quizzes.question.kind')}
              </Label>
              <Select value={kind} onValueChange={(k) => setKind(k as Kind)}>
                <SelectTrigger id='question-kind' className='w-full'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {KINDS.map((k) => (
                    <SelectItem key={k} value={k}>
                      {t(`quizzes.kinds.${k}`)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className='grid gap-2'>
              <Label htmlFor='question-points'>
                {t('quizzes.question.points')}
              </Label>
              <Input
                id='question-points'
                inputMode='numeric'
                value={points}
                onChange={(e) => setPoints(e.target.value.replace(/\D/g, ''))}
              />
            </div>
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='question-text'>{t('quizzes.question.text')}</Label>
            <Textarea
              id='question-text'
              value={text}
              maxLength={1000}
              rows={3}
              onChange={(e) => setText(e.target.value)}
            />
          </div>
          {kind === 'choice' && (
            <fieldset className='grid gap-2'>
              <legend className='mb-2 text-sm font-medium'>
                {t('quizzes.question.choices')}
              </legend>
              <RadioGroup
                value={String(correct)}
                onValueChange={(v) => setCorrect(Number(v))}
                className='grid gap-2'
              >
                {choices.map((c, i) => (
                  <div key={i} className='flex items-center gap-2'>
                    <RadioGroupItem
                      value={String(i)}
                      aria-label={t('quizzes.question.right', { n: i + 1 })}
                    />
                    <Input
                      aria-label={t('quizzes.question.choice', { n: i + 1 })}
                      value={c}
                      maxLength={300}
                      onChange={(e) =>
                        setChoices((list) =>
                          list.map((x, j) => (j === i ? e.target.value : x))
                        )
                      }
                    />
                    {choices.length > 2 && (
                      <Button
                        type='button'
                        size='icon'
                        variant='ghost'
                        aria-label={t('quizzes.question.removeChoice', {
                          n: i + 1,
                        })}
                        onClick={() => {
                          setChoices((list) => list.filter((_, j) => j !== i))
                          setCorrect((r) => (r === i ? 0 : r > i ? r - 1 : r))
                        }}
                      >
                        <X aria-hidden />
                      </Button>
                    )}
                  </div>
                ))}
              </RadioGroup>
              {choices.length < 6 && (
                <Button
                  type='button'
                  variant='outline'
                  size='sm'
                  className='w-fit'
                  onClick={() => setChoices((list) => [...list, ''])}
                >
                  <Plus aria-hidden /> {t('quizzes.question.addChoice')}
                </Button>
              )}
            </fieldset>
          )}
          {kind === 'truefalse' && (
            <fieldset className='grid gap-2'>
              <legend className='mb-2 text-sm font-medium'>
                {t('quizzes.question.isTrue')}
              </legend>
              <RadioGroup
                value={isTrue ? 'true' : 'false'}
                onValueChange={(v) => setIsTrue(v === 'true')}
                className='flex gap-4'
              >
                {(['true', 'false'] as const).map((v) => (
                  <label key={v} className='flex items-center gap-2 text-sm'>
                    <RadioGroupItem value={v} /> {t(`quizzes.${v}`)}
                  </label>
                ))}
              </RadioGroup>
            </fieldset>
          )}
          {kind === 'short' && (
            <div className='grid gap-2'>
              <Label htmlFor='question-accepted'>
                {t('quizzes.question.accepted')}
              </Label>
              <Textarea
                id='question-accepted'
                value={accepted}
                rows={3}
                onChange={(e) => setAccepted(e.target.value)}
              />
              <p className='text-xs text-muted-foreground'>
                {t('quizzes.question.acceptedHelp')}
              </p>
            </div>
          )}
          {kind === 'number' && (
            <div className='grid grid-cols-1 gap-4 sm:grid-cols-2'>
              <div className='grid gap-2'>
                <Label htmlFor='question-value'>
                  {t('quizzes.question.value')}
                </Label>
                <Input
                  id='question-value'
                  inputMode='decimal'
                  value={value}
                  onChange={(e) => setValue(e.target.value)}
                />
              </div>
              <div className='grid gap-2'>
                <Label htmlFor='question-range'>
                  {t('quizzes.question.range')}
                </Label>
                <Input
                  id='question-range'
                  inputMode='decimal'
                  value={range}
                  onChange={(e) => setRange(e.target.value)}
                />
              </div>
            </div>
          )}
          {error && (
            <p role='alert' className='text-sm text-destructive'>
              {error}
            </p>
          )}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={() => onClose(false)}>
            {t('quizzes.question.cancel')}
          </Button>
          <Button type='submit' form='question-form' disabled={busy}>
            {t('quizzes.question.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
