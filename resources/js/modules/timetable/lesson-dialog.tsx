import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, post, put } from '@/lib/api'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { type Lesson, type SectionWeek, dayName } from './api'

const NONE = '__none__'

/** Add or change one lesson: when, subject, teacher. Clashes come back from the server as field errors. */
export function LessonDialog({
  week,
  lesson,
  slot,
  onClose,
  onSaved,
}: {
  week: SectionWeek
  /** The lesson to change, or null to add one. */
  lesson: Lesson | null
  /** Where to add (day + period) when adding. */
  slot: { weekday: number; period: string } | null
  onClose: () => void
  onSaved: () => Promise<unknown>
}) {
  const { t, i18n } = useTranslation()
  const start = lesson
    ? { weekday: lesson.weekday, period: lesson.period.id }
    : slot
  const [when, setWhen] = useState(
    start ? `${start.weekday}|${start.period}` : ''
  )
  const [subject, setSubject] = useState(lesson?.subject.id ?? '')
  const [teacher, setTeacher] = useState(lesson?.teacher?.id ?? NONE)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  // Deleting needs a second tap on the same button.
  const [sure, setSure] = useState(false)

  // Every lesson time of the week, for example "Monday · P1 (08:00)".
  const slots = week.days.flatMap((d) =>
    (week.schedules.find((s) => s.id === d.schedule)?.periods ?? [])
      .filter((p) => !p.is_break)
      .map((p) => ({
        value: `${d.weekday}|${p.id}`,
        label: `${dayName(d.weekday, i18n.language)} · ${p.name} (${p.starts_at})`,
      }))
  )

  async function save(e: React.FormEvent) {
    e.preventDefault()
    const [weekday, period] = when.split('|')
    const found: Record<string, string> = {}
    if (!period) found.period = t('timetable.chooseWhen')
    if (!subject) found.subject = t('timetable.chooseSubject')
    setErrors(found)
    if (Object.keys(found).length > 0) return

    const body = {
      weekday: Number(weekday),
      period,
      subject,
      teacher: teacher === NONE ? null : teacher,
    }
    setBusy(true)
    try {
      const result = lesson
        ? await put<{ warnings: string[] }>(
            `/timetable/entries/${lesson.id}`,
            body
          )
        : await post<{ warnings: string[] }>('/timetable/entries', {
            ...body,
            section: week.section.id,
          })
      result.warnings.forEach((w) => toast.warning(w))
      await onSaved()
      onClose()
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0) {
        setErrors(
          Object.fromEntries(
            Object.entries(err.errors).map(([k, m]) => [
              k === 'weekday' ? 'period' : k,
              m[0] ?? '',
            ])
          )
        )
      } else {
        toast.error(err instanceof ApiError ? err.message : t('app.error'))
      }
    } finally {
      setBusy(false)
    }
  }

  async function remove() {
    if (!lesson) return
    setBusy(true)
    try {
      await del(`/timetable/entries/${lesson.id}`)
      await onSaved()
      onClose()
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  const field = (
    id: string,
    label: string,
    error: string | undefined,
    control: React.ReactNode
  ) => (
    <div className='grid gap-2'>
      <Label htmlFor={id}>{label}</Label>
      {control}
      {error && <p className='text-sm text-destructive'>{error}</p>}
    </div>
  )

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <form onSubmit={(e) => void save(e)} noValidate className='grid gap-4'>
          <DialogHeader>
            <DialogTitle>
              {lesson ? t('timetable.editLesson') : t('timetable.addLesson')} ·{' '}
              {week.section.name}
            </DialogTitle>
          </DialogHeader>
          {field(
            'lesson-when',
            t('timetable.when'),
            errors.period,
            <Select value={when} onValueChange={setWhen}>
              <SelectTrigger
                id='lesson-when'
                className='w-full'
                aria-invalid={Boolean(errors.period)}
              >
                <SelectValue placeholder={t('ui.choose')} />
              </SelectTrigger>
              <SelectContent>
                {slots.map((s) => (
                  <SelectItem key={s.value} value={s.value}>
                    {s.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
          {field(
            'lesson-subject',
            t('timetable.subject'),
            errors.subject,
            <Select value={subject} onValueChange={setSubject}>
              <SelectTrigger
                id='lesson-subject'
                className='w-full'
                aria-invalid={Boolean(errors.subject)}
              >
                <SelectValue placeholder={t('ui.choose')} />
              </SelectTrigger>
              <SelectContent>
                {week.subjects.map((s) => (
                  <SelectItem key={s.id} value={s.id}>
                    {s.name}
                    {s.per_week ? ` (${s.planned}/${s.per_week})` : ''}
                    {s.is_elective ? ` · ${t('timetable.elective')}` : ''}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
          {field(
            'lesson-teacher',
            t('timetable.teacher'),
            errors.teacher,
            <Select value={teacher} onValueChange={setTeacher}>
              <SelectTrigger
                id='lesson-teacher'
                className='w-full'
                aria-invalid={Boolean(errors.teacher)}
              >
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value={NONE}>{t('timetable.noTeacher')}</SelectItem>
                {week.teachers.map((p) => (
                  <SelectItem key={p.id} value={p.id}>
                    {p.name}
                    {p.assigned ? ` · ${t('timetable.teachesThisClass')}` : ''}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
          <DialogFooter className='gap-2 sm:justify-between'>
            {lesson ? (
              <Button
                type='button'
                variant='destructive'
                disabled={busy}
                onClick={() => (sure ? void remove() : setSure(true))}
              >
                {sure ? t('timetable.deleteSure') : t('app.delete')}
              </Button>
            ) : (
              <span />
            )}
            <div className='flex gap-2'>
              <Button type='button' variant='outline' onClick={onClose}>
                {t('app.cancel')}
              </Button>
              <Button type='submit' disabled={busy}>
                {t('app.save')}
              </Button>
            </div>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
