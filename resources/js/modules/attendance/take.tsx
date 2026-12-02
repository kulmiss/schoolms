import { useMemo, useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCheck, QrCode, StickyNote, WifiOff } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, NetworkError } from '@/lib/api'
import { withDeviceCopy } from '@/lib/offline-copy'
import { moduleOn, personalKey, useMe } from '@/lib/session'
import type { Me } from '@/lib/types'
import { useDates } from '@/lib/use-dates'
import { cn } from '@/lib/utils'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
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
  attendanceApi,
  type Kind,
  type Mark,
  type Sheet,
  type SheetQuery,
  STATUS_COLORS,
} from './api'
import {
  discard,
  keepForLater,
  outboxKey,
  type PendingSave,
  pendingFor,
  pendingSaves,
} from './outbox'
import { QrScanner } from './qr-scanner'

interface DayLesson {
  id: string
  period: { name: string; starts_at: string; ends_at: string }
  subject: { name: string }
}

type Marks = Record<string, { status: string; note: string }>

/** Pick a class, a day (and a lesson), then tap each student's mark and save. */
export function TakeAttendance({
  initial = {},
}: {
  /** Class, day and lesson to open with (from the Today screen). */
  initial?: { section?: string; date?: string; lesson?: string }
}) {
  const { t } = useTranslation()
  const me = useMe()
  // Copies on this phone belong to one person in one school.
  const scope = me ? personalKey(me, '') : ''
  const sections = useQuery({
    // Reads the phone's copy when offline, so it must run without internet too.
    networkMode: 'always',
    queryKey: ['attendance', 'sections', scope],
    queryFn: () =>
      withDeviceCopy(`${scope}attendance.sections`, attendanceApi.sections),
    enabled: scope !== '',
  })
  const [section, setSection] = useState(initial.section ?? '')
  const [date, setDate] = useState(initial.date ?? '')
  const [lesson, setLesson] = useState(initial.lesson ?? '')

  const data = sections.data
  const chosenSection = section || data?.data[0]?.id || ''
  const chosenDate = date || data?.today || ''
  const perLesson = data?.mode === 'period'

  if (sections.error instanceof NetworkError) {
    return (
      <Alert>
        <AlertDescription>{t('attendance.offline.noCopy')}</AlertDescription>
      </Alert>
    )
  }
  if (!data || !me) return null
  if (data.data.length === 0) {
    return <p className='text-muted-foreground'>{t('attendance.noClasses')}</p>
  }

  return (
    <div className='grid gap-4'>
      <div className='grid gap-3 sm:grid-cols-3'>
        <div className='grid gap-1'>
          <Label htmlFor='attendance-class'>{t('attendance.class')}</Label>
          <Select
            value={chosenSection}
            onValueChange={(v) => {
              setSection(v)
              setLesson('')
            }}
          >
            <SelectTrigger id='attendance-class' className='w-full'>
              <SelectValue placeholder={t('attendance.chooseClass')} />
            </SelectTrigger>
            <SelectContent>
              {data.data.map((s) => (
                <SelectItem key={s.id} value={s.id}>
                  {s.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='attendance-date'>{t('attendance.date')}</Label>
          <SchoolDateField
            id='attendance-date'
            value={chosenDate}
            onChange={(v) => {
              setDate(v)
              setLesson('')
            }}
          />
        </div>
        {perLesson && (
          <LessonPicker
            me={me}
            scope={scope}
            section={chosenSection}
            date={chosenDate}
            value={lesson}
            onChange={setLesson}
          />
        )}
      </div>
      {chosenSection && chosenDate && (!perLesson || lesson) && (
        <SheetView
          key={`${chosenSection}|${chosenDate}|${lesson}`}
          scope={scope}
          query={{
            section: chosenSection,
            date: chosenDate,
            lesson: lesson || undefined,
          }}
        />
      )}
    </div>
  )
}

function LessonPicker({
  me,
  scope,
  section,
  date,
  value,
  onChange,
}: {
  me: Me
  scope: string
  section: string
  date: string
  value: string
  onChange: (v: string) => void
}) {
  const { t } = useTranslation()
  const lessons = useQuery({
    // Reads the phone's copy when offline, so it must run without internet too.
    networkMode: 'always',
    queryKey: ['timetable', 'day', section, date, scope],
    queryFn: () =>
      withDeviceCopy(`${scope}attendance.lessons.${section}.${date}`, () =>
        get<{ closed: string | null; lessons: DayLesson[] }>(
          `/timetable/day?section=${section}&date=${date}`
        )
      ),
    enabled: section !== '' && date !== '' && moduleOn(me, 'timetable'),
  })
  const list = lessons.data?.lessons ?? []

  return (
    <div className='grid gap-1'>
      <Label htmlFor='attendance-lesson'>{t('attendance.lesson')}</Label>
      <Select
        value={value}
        onValueChange={onChange}
        disabled={list.length === 0}
      >
        <SelectTrigger id='attendance-lesson' className='w-full'>
          <SelectValue
            placeholder={
              lessons.data && list.length === 0
                ? t('attendance.noLessons')
                : t('attendance.chooseLesson')
            }
          />
        </SelectTrigger>
        <SelectContent>
          {list.map((l) => (
            <SelectItem key={l.id} value={l.id}>
              {l.period.starts_at}–{l.period.ends_at} · {l.subject.name}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
    </div>
  )
}

/** Marks to start with: a save waiting on this phone, else the saved marks, else present. */
function startingMarks(sheet: Sheet, pending: PendingSave | undefined): Marks {
  const present = sheet.statuses.find((s) => s.key === 'present')?.id ?? ''
  const waiting = new Map(pending?.marks.map((m) => [m.student, m]))
  return Object.fromEntries(
    sheet.students.map((s) => {
      const mark = waiting.get(s.id) ?? s.mark
      return [s.id, { status: mark?.status ?? present, note: mark?.note ?? '' }]
    })
  )
}

function SheetView({ scope, query }: { scope: string; query: SheetQuery }) {
  const queryKey = ['attendance', 'sheet', query, scope] as const
  const sheet = useQuery({
    // Reads the phone's copy when offline, so it must run without internet too.
    networkMode: 'always',
    queryKey,
    queryFn: () =>
      withDeviceCopy(
        `${scope}attendance.sheet.${query.section}.${query.date}.${query.lesson ?? ''}`,
        () => attendanceApi.sheet(query)
      ),
  })
  const outbox = useQuery({
    // Reads the phone's copy when offline, so it must run without internet too.
    networkMode: 'always',
    queryKey: [...outboxKey, scope],
    queryFn: () => pendingSaves(scope),
  })

  if (!sheet.data || !outbox.data) return null
  const pending = pendingFor(outbox.data, query)
  // A new editor (fresh marks) each time the saved list or the waiting save changes.
  return (
    <SheetEditor
      key={`${sheet.data.taken?.changed_at ?? 'new'}|${pending?.id ?? ''}|${pending?.error ?? ''}`}
      scope={scope}
      query={query}
      queryKey={queryKey}
      data={sheet.data}
      pending={pending}
    />
  )
}

function SheetEditor({
  scope,
  query,
  queryKey,
  data,
  pending,
}: {
  scope: string
  query: SheetQuery
  queryKey: readonly unknown[]
  data: Sheet
  pending: PendingSave | undefined
}) {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  // A save the school refused is shown with its reason; the list starts from the school's marks.
  const waiting = pending && pending.error === null ? pending : undefined
  const [marks, setMarks] = useState<Marks>(() => startingMarks(data, waiting))
  const [notes, setNotes] = useState<Record<string, boolean>>({})
  const [busy, setBusy] = useState(false)
  const [scanning, setScanning] = useState(false)
  // One id per save: sending the same save again (bad network) saves it once.
  const clientId = useRef<string>(waiting?.id ?? crypto.randomUUID())

  const kinds = useMemo(() => {
    const byId = new Map(data.statuses.map((s) => [s.id, s.counts_as]))
    const counts: Record<Kind, number> = {
      present: 0,
      absent: 0,
      late: 0,
      excused: 0,
    }
    for (const m of Object.values(marks)) {
      const kind = byId.get(m.status)
      if (kind) counts[kind] += 1
    }
    return counts
  }, [marks, data])

  if (data.closed) {
    return (
      <Alert>
        <AlertDescription>
          {t(`attendance.closed.${data.closed}`, { name: data.holiday ?? '' })}
        </AlertDescription>
      </Alert>
    )
  }

  if (data.students.length === 0) {
    return <p className='text-muted-foreground'>{t('attendance.noStudents')}</p>
  }

  const editable = data.locked === null
  const present = data.statuses.find((s) => s.key === 'present')
  // The version the teacher opened; a waiting save keeps the version it was made on.
  const baseVersion = waiting?.base_version ?? data.taken?.version ?? 0

  /** Changes one student's mark or note; any change makes a new save id. */
  function change(student: string, patch: Partial<Marks[string]>) {
    clientId.current = crypto.randomUUID()
    setMarks((m) => ({
      ...m,
      [student]: { status: '', note: '', ...m[student], ...patch },
    }))
  }

  function allPresent(id: string) {
    clientId.current = crypto.randomUUID()
    setMarks((m) =>
      Object.fromEntries(
        Object.entries(m).map(([s, v]) => [s, { ...v, status: id }])
      )
    )
  }

  async function save() {
    const list: Mark[] = Object.entries(marks).map(([student, m]) => ({
      student,
      status: m.status,
      note: m.note.trim() === '' ? null : m.note,
    }))
    setBusy(true)
    try {
      const saved = await attendanceApi.save(
        query,
        list,
        clientId.current,
        baseVersion
      )
      // Sent: an older copy waiting on this phone is no longer needed.
      if (pending) await discard(scope, pending.id)
      client.setQueryData(queryKey, { ...saved, offline: false })
      await client.invalidateQueries({ queryKey: outboxKey })
      toast.success(t('attendance.saved'))
    } catch (e) {
      if (e instanceof NetworkError) {
        await keepForLater(scope, {
          id: clientId.current,
          query,
          label: data.lesson?.subject
            ? `${data.section.label} · ${data.lesson.subject}`
            : data.section.label,
          marks: list,
          base_version: baseVersion,
          saved_at: new Date().toISOString(),
          error: null,
        })
        await client.invalidateQueries({ queryKey: outboxKey })
        toast.info(t('attendance.offline.kept'))
      } else {
        toast.error(e instanceof ApiError ? e.message : t('app.error'))
      }
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className='grid gap-3'>
      {data.offline && (
        <Alert>
          <WifiOff />
          <AlertDescription>{t('attendance.offline.copy')}</AlertDescription>
        </Alert>
      )}
      {pending && (
        <Alert variant={pending.error ? 'destructive' : 'default'}>
          <AlertDescription className='grid gap-2'>
            {pending.error
              ? t('attendance.offline.refused', { reason: pending.error })
              : t('attendance.offline.waiting', {
                  time: dates.dateTime(pending.saved_at),
                })}
            {pending.error && (
              <Button
                variant='outline'
                size='sm'
                className='w-fit'
                onClick={() =>
                  void discard(scope, pending.id).then(() =>
                    client.invalidateQueries({ queryKey: ['attendance'] })
                  )
                }
              >
                {t('attendance.offline.discard')}
              </Button>
            )}
          </AlertDescription>
        </Alert>
      )}
      {data.locked && (
        <Alert>
          <AlertDescription>
            {t(`attendance.locked.${data.locked}`)}
          </AlertDescription>
        </Alert>
      )}
      <div className='flex flex-wrap items-center justify-between gap-2'>
        <p className='text-sm text-muted-foreground' aria-live='polite'>
          {data.taken
            ? t('attendance.takenAt', {
                time: dates.dateTime(data.taken.changed_at),
              })
            : t('attendance.notSaved')}{' '}
          {t('attendance.counts', kinds)}
          {data.taken?.sent_late && (
            <span className='block'>
              {t('attendance.sentLate', {
                time: dates.dateTime(data.taken.sent_late),
              })}
            </span>
          )}
        </p>
        {editable && present && (
          <div className='flex flex-wrap gap-2'>
            <Button
              variant='outline'
              size='sm'
              onClick={() => allPresent(present.id)}
            >
              <CheckCheck />
              {t('attendance.allPresent')}
            </Button>
            {data.students.some((st) => st.qr) && (
              <Button
                variant='outline'
                size='sm'
                onClick={() => setScanning(true)}
              >
                <QrCode />
                {t('attendance.scan.button')}
              </Button>
            )}
          </div>
        )}
      </div>
      <ul className='divide-y rounded-md border'>
        {data.students.map((student) => {
          const mark = marks[student.id]
          const hasNote = (mark?.note ?? '') !== ''
          return (
            <li
              key={student.id}
              className='grid gap-2 p-3 sm:flex sm:flex-wrap sm:items-center sm:justify-between'
            >
              <div className='min-w-0'>
                <p className='truncate font-medium'>{student.name}</p>
                {student.number && (
                  <p className='text-xs text-muted-foreground'>
                    {student.number}
                  </p>
                )}
              </div>
              <div className='flex flex-wrap items-center gap-1'>
                <div
                  role='radiogroup'
                  aria-label={t('attendance.markFor', { name: student.name })}
                  className='flex flex-wrap gap-1'
                >
                  {data.statuses.map((s) => {
                    const on = mark?.status === s.id
                    return (
                      <Button
                        key={s.id}
                        type='button'
                        role='radio'
                        aria-checked={on}
                        aria-label={s.name}
                        title={s.name}
                        variant={on ? 'default' : 'outline'}
                        size='sm'
                        disabled={!editable}
                        className={cn(
                          'min-w-10 font-semibold',
                          on && STATUS_COLORS[s.color]
                        )}
                        onClick={() => change(student.id, { status: s.id })}
                      >
                        {s.code}
                      </Button>
                    )
                  })}
                </div>
                {editable && (
                  <Button
                    type='button'
                    variant='ghost'
                    size='icon'
                    aria-label={t('attendance.noteFor', { name: student.name })}
                    aria-pressed={notes[student.id] === true || hasNote}
                    onClick={() =>
                      setNotes((n) => ({ ...n, [student.id]: !n[student.id] }))
                    }
                  >
                    <StickyNote />
                  </Button>
                )}
              </div>
              {(notes[student.id] || hasNote) && (
                <Input
                  className='sm:basis-full'
                  aria-label={t('attendance.noteFor', { name: student.name })}
                  value={mark?.note ?? ''}
                  maxLength={200}
                  disabled={!editable}
                  onChange={(e) => change(student.id, { note: e.target.value })}
                />
              )}
            </li>
          )
        })}
      </ul>
      {editable && (
        <div className='sticky bottom-2 flex justify-end'>
          <Button size='lg' disabled={busy} onClick={() => void save()}>
            {t('attendance.save')}
          </Button>
        </div>
      )}
      <Dialog open={scanning} onOpenChange={setScanning}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('attendance.scan.title')}</DialogTitle>
            <DialogDescription>{t('attendance.scan.help')}</DialogDescription>
          </DialogHeader>
          {scanning && present && (
            <QrScanner
              onCode={(code) => {
                const student = data.students.find((st) => st.qr === code)
                if (!student) {
                  toast.error(t('attendance.scan.notInClass'))
                  return
                }
                change(student.id, { status: present.id })
                toast.success(
                  t('attendance.scan.marked', { name: student.name })
                )
              }}
            />
          )}
          <DialogFooter>
            <Button onClick={() => setScanning(false)}>
              {t('attendance.scan.done')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
