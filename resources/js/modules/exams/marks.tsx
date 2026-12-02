import { useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, NetworkError } from '@/lib/api'
import { withDeviceCopy } from '@/lib/offline-copy'
import { personalKey, useMe } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { cn } from '@/lib/utils'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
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
  examsApi,
  type MarkInput,
  type MarkSheet,
  type MarkValue,
  type Setup,
  type SheetRef,
} from './api'
import {
  cellText,
  gradeFor,
  readCell,
  readWord,
  round2,
  wordValue,
} from './cells'
import { AskChangeDialog } from './changes'
import {
  discardMarks,
  keepMarks,
  marksOutboxKey,
  type PendingMarks,
  pendingMarks,
  pendingSheet,
} from './outbox'

export function MarksTab({ setup }: { setup: Setup }) {
  const { t } = useTranslation()
  const me = useMe()
  const scope = me ? personalKey(me, '') : ''
  const year = setup.years.find((y) => y.is_current) ?? setup.years[0]
  const today = new Date().toISOString().slice(0, 10)
  const [term, setTerm] = useState(
    () =>
      year?.terms.find((tm) => tm.starts_on <= today && today <= tm.ends_on)
        ?.id ??
      year?.terms[0]?.id ??
      ''
  )
  const [exam, setExam] = useState('')
  const [open, setOpen] = useState<SheetRef | null>(null)
  const exams = useQuery({
    queryKey: ['exams', 'list', term, scope],
    queryFn: () =>
      withDeviceCopy(`${scope}exams.list.${term}`, () => examsApi.list(term)),
    enabled: term !== '' && scope !== '',
    networkMode: 'always',
  })
  const choices = (exams.data?.data ?? []).filter((e) => e.status !== 'draft')
  const chosen = exam || choices.find((e) => e.status === 'open')?.id || ''
  const sheets = useQuery({
    queryKey: ['exams', 'sheets', chosen, scope],
    queryFn: () =>
      withDeviceCopy(`${scope}exams.sheets.${chosen}`, () =>
        examsApi.sheets(chosen)
      ),
    enabled: chosen !== '' && scope !== '',
    networkMode: 'always',
  })

  if (open) return <SheetPage ref_={open} onBack={() => setOpen(null)} />

  return (
    <div className='grid gap-4'>
      <WaitingMarks scope={scope} />
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='marks-term'>{t('exams.term')}</Label>
          <Select
            value={term}
            onValueChange={(v) => {
              setTerm(v)
              setExam('')
            }}
          >
            <SelectTrigger id='marks-term' className='w-40'>
              <SelectValue placeholder={t('exams.chooseTerm')} />
            </SelectTrigger>
            <SelectContent>
              {year?.terms.map((tm) => (
                <SelectItem key={tm.id} value={tm.id}>
                  {tm.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='marks-exam'>{t('exams.marks.exam')}</Label>
          <Select value={chosen} onValueChange={setExam}>
            <SelectTrigger id='marks-exam' className='w-52'>
              <SelectValue placeholder={t('exams.marks.chooseExam')} />
            </SelectTrigger>
            <SelectContent>
              {choices.map((e) => (
                <SelectItem key={e.id} value={e.id}>
                  {e.name} · {t(`exams.status.${e.status}`)}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      </div>
      {exams.data && !choices.some((e) => e.status === 'open') && (
        <p className='text-muted-foreground'>{t('exams.marks.noExams')}</p>
      )}
      {sheets.data && sheets.data.data.length === 0 && (
        <p className='text-muted-foreground'>{t('exams.marks.noSheets')}</p>
      )}
      <ul className='grid gap-2 sm:grid-cols-2 lg:grid-cols-3'>
        {sheets.data?.data.map((s) => {
          const done = s.students > 0 && s.entered >= s.students
          return (
            <li key={`${s.id}.${s.section.id}`}>
              <button
                type='button'
                className='flex w-full items-center justify-between gap-2 rounded-md border p-3 text-left hover:bg-accent'
                onClick={() => setOpen({ sheet: s.id, section: s.section.id })}
              >
                <span className='min-w-0'>
                  <span className='block font-medium'>{s.subject.name}</span>
                  <span className='block text-sm text-muted-foreground'>
                    {s.section.label}
                  </span>
                </span>
                <Badge variant={done ? 'secondary' : 'outline'}>
                  {t('exams.marks.entered', {
                    entered: s.entered,
                    students: s.students,
                  })}
                </Badge>
              </button>
            </li>
          )
        })}
      </ul>
    </div>
  )
}

/** Sheets kept on this phone: waiting to be sent, or refused by the school. */
function WaitingMarks({ scope }: { scope: string }) {
  const { t } = useTranslation()
  const outbox = useQuery({
    queryKey: [...marksOutboxKey, scope],
    queryFn: () => pendingMarks(scope),
    enabled: scope !== '',
    networkMode: 'always',
  })
  const waiting = (outbox.data ?? []).filter((i) => i.error === null).length
  const refused = (outbox.data ?? []).filter((i) => i.error !== null).length
  if (waiting === 0 && refused === 0) return null
  return (
    <Alert>
      <AlertDescription>
        {waiting > 0 && t('exams.marks.waiting', { count: waiting })}{' '}
        {refused > 0 && t('exams.marks.refusedCount', { count: refused })}
      </AlertDescription>
    </Alert>
  )
}

function SheetPage({ ref_, onBack }: { ref_: SheetRef; onBack: () => void }) {
  const { t } = useTranslation()
  const me = useMe()
  const scope = me ? personalKey(me, '') : ''
  const sheet = useQuery({
    queryKey: ['exams', 'marks', ref_.sheet, ref_.section, scope],
    queryFn: () =>
      withDeviceCopy(`${scope}exams.marks.${ref_.sheet}.${ref_.section}`, () =>
        examsApi.marks({ sheet: ref_.sheet, section: ref_.section })
      ),
    enabled: scope !== '',
    networkMode: 'always',
  })
  const outbox = useQuery({
    queryKey: [...marksOutboxKey, scope],
    queryFn: () => pendingMarks(scope),
    enabled: scope !== '',
    networkMode: 'always',
  })

  return (
    <div className='grid gap-4'>
      <div>
        <Button variant='ghost' size='sm' onClick={onBack}>
          <ArrowLeft /> {t('exams.marks.back')}
        </Button>
      </div>
      {sheet.error instanceof NetworkError && (
        <Alert>
          <AlertDescription>{t('exams.marks.noCopy')}</AlertDescription>
        </Alert>
      )}
      {sheet.data && outbox.data && (
        <SheetEditor
          key={`${sheet.data.version}:${pendingSheet(outbox.data, ref_)?.id ?? ''}`}
          data={sheet.data}
          pending={pendingSheet(outbox.data, ref_)}
          scope={scope}
        />
      )}
    </div>
  )
}

function SheetEditor({
  data,
  pending,
  scope,
}: {
  data: MarkSheet & { offline: boolean }
  pending: PendingMarks | undefined
  scope: string
}) {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const words = data.scale.kind === 'words'
  const ref: SheetRef = { sheet: data.sheet, section: data.section.id }
  const start = (id: string, saved: MarkValue | null) => {
    const kept = pending?.marks.find((m) => m.student === id)
    const mark: MarkValue | null = kept
      ? kept.state === null
        ? null
        : { state: kept.state, score: kept.score, word: kept.word }
      : saved
    return words ? wordValue(mark) : cellText(mark)
  }
  const [cells, setCells] = useState<Record<string, string>>(() =>
    Object.fromEntries(data.students.map((s) => [s.id, start(s.id, s.mark)]))
  )
  const [busy, setBusy] = useState(false)
  const inputs = useRef<(HTMLInputElement | null)[]>([])
  const [asking, setAsking] = useState<MarkSheet['students'][number] | null>(
    null
  )
  const published = data.locked === 'published' && !data.offline
  const editable = data.locked === null
  const bands = data.scale.bands

  const parsed = data.students.map((s) => {
    const text = cells[s.id] ?? ''
    if (words) return { s, value: readWord(text) }
    const read = readCell(text, data.max_marks)
    return {
      s,
      value: read === null ? null : { ...read, word: null },
    }
  })
  const wrong = parsed.filter((p) => p.value === null).length
  const entered = parsed.filter((p) => p.value?.state != null).length
  const scores = parsed
    .map((p) => p.value)
    .filter((v) => v?.state === 'scored' && v.score !== null)
    .map((v) => ((v?.score ?? 0) * 100) / data.max_marks)
  const average =
    scores.length === 0
      ? null
      : round2(scores.reduce((a, b) => a + b, 0) / scores.length)

  const move = (i: number, by: number) => inputs.current[i + by]?.focus()

  function paste(i: number, e: React.ClipboardEvent<HTMLInputElement>) {
    const lines = e.clipboardData
      .getData('text')
      .replace(/\r/g, '')
      .split('\n')
      .map((l) => l.split('\t')[0] ?? '')
    if (lines.length <= 1) return
    e.preventDefault()
    setCells((c) => {
      const next = { ...c }
      lines.forEach((line, n) => {
        const student = data.students[i + n]
        if (student) next[student.id] = line.trim()
      })
      return next
    })
  }

  async function save() {
    const marks: MarkInput[] = parsed.map((p) => ({
      student: p.s.id,
      state: p.value?.state ?? null,
      score: p.value?.score ?? null,
      word: p.value?.word ?? null,
    }))
    const id = crypto.randomUUID()
    setBusy(true)
    try {
      const fresh = await examsApi.saveMarks(ref, marks, id, data.version)
      if (pending) await discardMarks(scope, pending.id)
      client.setQueryData(['exams', 'marks', ref.sheet, ref.section, scope], {
        ...fresh,
        offline: false,
      })
      await client.invalidateQueries({ queryKey: marksOutboxKey })
      await client.invalidateQueries({ queryKey: ['exams', 'sheets'] })
      toast.success(t('exams.marks.saved'))
    } catch (e) {
      if (e instanceof NetworkError) {
        await keepMarks(scope, {
          id,
          ref,
          label: `${data.exam.name} · ${data.subject.name} · ${data.section.label}`,
          marks,
          base_version: data.version,
          saved_at: new Date().toISOString(),
          error: null,
        })
        await client.invalidateQueries({ queryKey: marksOutboxKey })
        toast.info(t('exams.marks.kept'))
      } else {
        toast.error(e instanceof ApiError ? e.message : t('app.error'))
      }
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className='grid gap-3' aria-labelledby='sheet-title'>
      <div>
        <h2 id='sheet-title' className='text-lg font-semibold'>
          {data.subject.name} · {data.section.label}
        </h2>
        <p className='text-sm text-muted-foreground'>
          {data.exam.name} ·{' '}
          {words
            ? t('exams.wordsOnly')
            : t('exams.outOf', { max: data.max_marks })}{' '}
          ·{' '}
          {t('exams.marks.entered', {
            entered,
            students: data.students.length,
          })}
          {average !== null && ` · ${t('exams.marks.average', { average })}`}
        </p>
      </div>
      {data.offline && (
        <Alert>
          <AlertDescription>{t('exams.marks.offlineCopy')}</AlertDescription>
        </Alert>
      )}
      {pending && (
        <Alert variant={pending.error ? 'destructive' : 'default'}>
          <AlertDescription className='flex flex-wrap items-center gap-2'>
            {pending.error
              ? t('exams.marks.refused', { reason: pending.error })
              : t('exams.marks.waitingSince', {
                  time: dates.dateTime(pending.saved_at),
                })}
            <Button
              variant='outline'
              size='sm'
              onClick={() =>
                void discardMarks(scope, pending.id).then(() =>
                  client.invalidateQueries({ queryKey: marksOutboxKey })
                )
              }
            >
              {t('exams.marks.discard')}
            </Button>
          </AlertDescription>
        </Alert>
      )}
      {data.locked_message && (
        <Alert>
          <AlertDescription>{data.locked_message}</AlertDescription>
        </Alert>
      )}
      {editable && !words && (
        <p className='text-xs text-muted-foreground'>{t('exams.marks.help')}</p>
      )}
      {data.students.length === 0 && (
        <p className='text-muted-foreground'>{t('exams.marks.noStudents')}</p>
      )}
      <ol className='grid gap-1'>
        {parsed.map(({ s, value }, i) => {
          const percent =
            !words && value?.state === 'scored' && value.score !== null
              ? round2((value.score * 100) / data.max_marks)
              : null
          const band =
            percent !== null
              ? gradeFor(bands, percent)
              : words && value?.word
                ? bands.find((b) => b.label === value.word)
                : undefined
          return (
            <li
              key={s.id}
              className='grid grid-cols-[1.5rem_1fr_6rem] items-center gap-2 rounded-md border px-2 py-1 sm:grid-cols-[2rem_1fr_7rem_4rem_3rem]'
            >
              <span className='text-xs text-muted-foreground'>{i + 1}</span>
              <span className='min-w-0'>
                <span className='block truncate text-sm font-medium'>
                  {s.name}
                </span>
                {s.number && (
                  <span className='block text-xs text-muted-foreground'>
                    {s.number}
                  </span>
                )}
              </span>
              {words ? (
                <select
                  aria-label={t('exams.marks.markFor', { name: s.name })}
                  className='h-9 rounded-md border bg-background px-2 text-sm'
                  disabled={!editable}
                  value={cells[s.id] ?? ''}
                  onChange={(e) =>
                    setCells((c) => ({ ...c, [s.id]: e.target.value }))
                  }
                >
                  <option value=''>—</option>
                  {bands.map((b) => (
                    <option key={b.label} value={`word:${b.label}`}>
                      {b.label}
                    </option>
                  ))}
                  <option value='state:absent'>
                    {t('exams.marks.absent')}
                  </option>
                  <option value='state:excused'>
                    {t('exams.marks.excused')}
                  </option>
                </select>
              ) : (
                <Input
                  ref={(el) => {
                    inputs.current[i] = el
                  }}
                  aria-label={t('exams.marks.markFor', { name: s.name })}
                  aria-invalid={value === null}
                  inputMode='decimal'
                  autoComplete='off'
                  className={cn(
                    'h-9 text-right font-mono',
                    value === null && 'border-destructive'
                  )}
                  disabled={!editable}
                  value={cells[s.id] ?? ''}
                  onChange={(e) =>
                    setCells((c) => ({ ...c, [s.id]: e.target.value }))
                  }
                  onPaste={(e) => paste(i, e)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter' || e.key === 'ArrowDown') {
                      e.preventDefault()
                      move(i, 1)
                    } else if (e.key === 'ArrowUp') {
                      e.preventDefault()
                      move(i, -1)
                    }
                  }}
                />
              )}
              <span className='hidden text-right text-sm tabular-nums sm:block'>
                {percent !== null ? `${percent}%` : ''}
              </span>
              {published && (
                <Button
                  variant='outline'
                  size='sm'
                  className='col-span-full w-fit'
                  onClick={() => setAsking(s)}
                >
                  {t('exams.changes.ask')}
                </Button>
              )}
              <span
                className={cn(
                  'hidden text-center text-sm font-semibold sm:block',
                  band && !band.is_pass && 'text-destructive'
                )}
              >
                {band?.label ?? ''}
              </span>
            </li>
          )
        })}
      </ol>
      {wrong > 0 && (
        <p className='text-sm text-destructive' role='alert'>
          {t('exams.marks.wrong', { count: wrong, max: data.max_marks })}
        </p>
      )}
      {asking && (
        <AskChangeDialog
          sheet={data}
          student={asking}
          onClose={() => setAsking(null)}
        />
      )}
      {editable && data.students.length > 0 && (
        <div>
          <Button onClick={() => void save()} disabled={busy || wrong > 0}>
            {t('exams.marks.save')}
          </Button>
        </div>
      )}
    </section>
  )
}
