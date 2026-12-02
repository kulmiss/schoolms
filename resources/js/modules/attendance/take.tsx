import { useMemo, useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCheck, StickyNote } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get } from '@/lib/api'
import { moduleOn, useMe } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { cn } from '@/lib/utils'
import { Alert, AlertDescription } from '@/components/ui/alert'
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
import { SchoolDateField } from '@/components/school-date-field'
import {
  attendanceApi,
  type Kind,
  type Sheet,
  type SheetQuery,
  STATUS_COLORS,
} from './api'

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
  const sections = useQuery({
    queryKey: ['attendance', 'sections'],
    queryFn: attendanceApi.sections,
  })
  const [section, setSection] = useState(initial.section ?? '')
  const [date, setDate] = useState(initial.date ?? '')
  const [lesson, setLesson] = useState(initial.lesson ?? '')

  const data = sections.data
  const chosenSection = section || data?.data[0]?.id || ''
  const chosenDate = date || data?.today || ''
  const perLesson = data?.mode === 'period'

  if (!data) return null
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
  section,
  date,
  value,
  onChange,
}: {
  section: string
  date: string
  value: string
  onChange: (v: string) => void
}) {
  const { t } = useTranslation()
  const me = useMe()
  const lessons = useQuery({
    queryKey: ['timetable', 'day', section, date],
    queryFn: () =>
      get<{ closed: string | null; lessons: DayLesson[] }>(
        `/timetable/day?section=${section}&date=${date}`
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

function startingMarks(sheet: Sheet): Marks {
  const present = sheet.statuses.find((s) => s.key === 'present')?.id ?? ''
  return Object.fromEntries(
    sheet.students.map((s) => [
      s.id,
      { status: s.mark?.status ?? present, note: s.mark?.note ?? '' },
    ])
  )
}

function SheetView({ query }: { query: SheetQuery }) {
  const queryKey = ['attendance', 'sheet', query] as const
  const sheet = useQuery({
    queryKey,
    queryFn: () => attendanceApi.sheet(query),
  })

  if (!sheet.data) return null
  // A new editor (with fresh marks) each time the saved list changes.
  return (
    <SheetEditor
      key={sheet.data.taken?.changed_at ?? 'new'}
      query={query}
      queryKey={queryKey}
      data={sheet.data}
    />
  )
}

function SheetEditor({
  query,
  queryKey,
  data,
}: {
  query: SheetQuery
  queryKey: readonly unknown[]
  data: Sheet
}) {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const [marks, setMarks] = useState<Marks>(() => startingMarks(data))
  const [notes, setNotes] = useState<Record<string, boolean>>({})
  const [busy, setBusy] = useState(false)
  // One id per save: sending the same save again (bad network) saves it once.
  const clientId = useRef<string>(crypto.randomUUID())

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
    setBusy(true)
    try {
      const saved = await attendanceApi.save(
        query,
        Object.entries(marks).map(([student, m]) => ({
          student,
          status: m.status,
          note: m.note.trim() === '' ? null : m.note,
        })),
        clientId.current
      )
      client.setQueryData(queryKey, saved)
      toast.success(t('attendance.saved'))
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className='grid gap-3'>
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
        </p>
        {editable && present && (
          <Button
            variant='outline'
            size='sm'
            onClick={() => allPresent(present.id)}
          >
            <CheckCheck />
            {t('attendance.allPresent')}
          </Button>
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
    </div>
  )
}
