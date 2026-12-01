import { useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, get, put } from '@/lib/api'
import { zonedParts } from '@/lib/dates'
import { useSchoolFormat } from '@/lib/session'
import { Badge } from '@/components/ui/badge'
import { Card, CardContent } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { SchoolDateField } from '@/components/school-date-field'
import { type Lesson, type Person } from './api'

interface Absence {
  date: string
  closed: string | null
  lessons: (Lesson & {
    substitution: {
      id: string
      substitute: { id: string; name: string | null } | null
      note: string | null
    } | null
    free: Person[]
  })[]
}

const KEEP = '__teacher__'
const CANCEL = '__cancel__'
const pad = (n: number, w = 2) => String(n).padStart(w, '0')

/** A teacher is absent on a date: choose who takes each lesson, or cancel it. */
export function Substitutions({ canManage }: { canManage: boolean }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const { timezone } = useSchoolFormat()
  const today = useMemo(() => {
    const p = zonedParts(new Date().toISOString(), timezone)
    return `${pad(p.year, 4)}-${pad(p.month)}-${pad(p.day)}`
  }, [timezone])
  const [date, setDate] = useState(today)
  const [teacher, setTeacher] = useState('')
  const people = useQuery({
    queryKey: ['timetable', 'teachers'],
    queryFn: () => get<{ data: Person[] }>('/timetable/teachers'),
  })
  const absence = useQuery({
    queryKey: ['timetable', 'absence', date, teacher],
    queryFn: () =>
      get<Absence>(`/timetable/absence?date=${date}&teacher=${teacher}`),
    enabled: teacher !== '' && date !== '',
  })

  async function choose(lessonId: string, value: string) {
    try {
      if (value === KEEP) {
        // No substitution: the teacher teaches after all.
        const current = absence.data?.lessons.find(
          (l) => l.id === lessonId
        )?.substitution
        if (current) await del(`/timetable/substitutions/${current.id}`)
      } else {
        await put('/timetable/substitutions', {
          lesson: lessonId,
          date,
          substitute: value === CANCEL ? null : value,
        })
      }
      await client.invalidateQueries({ queryKey: ['timetable'] })
      toast.success(t('timetable.subSaved'))
    } catch (e) {
      toast.error(
        e instanceof ApiError
          ? (Object.values(e.errors)[0]?.[0] ?? e.message)
          : t('app.error')
      )
    }
  }

  return (
    <div className='flex flex-col gap-4'>
      <div className='grid gap-4 sm:grid-cols-2 lg:max-w-2xl'>
        <div className='grid gap-2'>
          <Label htmlFor='sub-date'>{t('timetable.date')}</Label>
          <SchoolDateField id='sub-date' value={date} onChange={setDate} />
        </div>
        <div className='grid gap-2'>
          <Label htmlFor='sub-teacher'>{t('timetable.absentTeacher')}</Label>
          <Select value={teacher} onValueChange={setTeacher}>
            <SelectTrigger id='sub-teacher' className='w-full'>
              <SelectValue placeholder={t('ui.choose')} />
            </SelectTrigger>
            <SelectContent>
              {people.data?.data.map((p) => (
                <SelectItem key={p.id} value={p.id}>
                  {p.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      </div>

      {absence.data?.closed && (
        <p className='text-muted-foreground'>
          {t('timetable.closed', { reason: absence.data.closed })}
        </p>
      )}
      {absence.data &&
        !absence.data.closed &&
        absence.data.lessons.length === 0 && (
          <p className='text-muted-foreground'>
            {t('timetable.noLessonsThatDay')}
          </p>
        )}

      {absence.data?.lessons.map((l) => {
        const value = l.substitution
          ? (l.substitution.substitute?.id ?? CANCEL)
          : KEEP
        return (
          <Card key={l.id} className='py-3'>
            <CardContent className='flex flex-wrap items-center justify-between gap-3'>
              <div>
                <p className='font-medium'>
                  {l.period.name} · {l.period.starts_at}–{l.period.ends_at}
                </p>
                <p className='text-sm text-muted-foreground'>
                  {l.section.name} · {l.subject.name}
                </p>
              </div>
              {canManage ? (
                <Select
                  value={value}
                  onValueChange={(v) => void choose(l.id, v)}
                >
                  <SelectTrigger
                    className='w-full sm:w-64'
                    aria-label={t('timetable.whoTakes', {
                      period: l.period.name,
                    })}
                  >
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value={KEEP}>
                      {t('timetable.notAbsent')}
                    </SelectItem>
                    <SelectItem value={CANCEL}>
                      {t('timetable.cancelled')}
                    </SelectItem>
                    {l.substitution?.substitute &&
                      !l.free.some(
                        (f) => f.id === l.substitution?.substitute?.id
                      ) && (
                        <SelectItem value={l.substitution.substitute.id}>
                          {l.substitution.substitute.name}
                        </SelectItem>
                      )}
                    {l.free.map((f) => (
                      <SelectItem key={f.id} value={f.id}>
                        {f.name}
                        {f.assigned
                          ? ` · ${t('timetable.teachesThisClass')}`
                          : ''}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              ) : (
                <Badge variant='outline'>
                  {l.substitution
                    ? (l.substitution.substitute?.name ??
                      t('timetable.cancelled'))
                    : t('timetable.notAbsent')}
                </Badge>
              )}
            </CardContent>
          </Card>
        )
      })}
    </div>
  )
}
