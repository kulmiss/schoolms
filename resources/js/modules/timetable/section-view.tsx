import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, put } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { type Lesson, type SectionWeek } from './api'
import { LessonDialog } from './lesson-dialog'
import { WeekGrid } from './week-grid'

interface ClassRow {
  id: string
  name: string
  sections: { id: string; name: string }[]
}

export function SectionView({ canManage }: { canManage: boolean }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const classes = useQuery({
    queryKey: ['academic', 'classes'],
    queryFn: () => get<{ data: ClassRow[] }>('/academic/classes'),
  })
  const sections = (classes.data?.data ?? []).flatMap((c) =>
    c.sections.map((s) => ({ id: s.id, name: `${c.name} ${s.name}` }))
  )
  const [chosen, setChosen] = useState('')
  const section = chosen || sections[0]?.id || ''
  const key = ['timetable', 'section', section]
  const week = useQuery({
    queryKey: key,
    queryFn: () => get<SectionWeek>(`/timetable/sections/${section}`),
    enabled: section !== '',
  })
  const [editing, setEditing] = useState<{
    lesson: Lesson | null
    slot: { weekday: number; period: string } | null
  } | null>(null)

  const refresh = () => client.invalidateQueries({ queryKey: ['timetable'] })

  async function move(lesson: Lesson, weekday: number, period: string) {
    try {
      const result = await put<{ warnings: string[] }>(
        `/timetable/entries/${lesson.id}`,
        {
          weekday,
          period,
          subject: lesson.subject.id,
          teacher: lesson.teacher?.id ?? null,
        }
      )
      result.warnings.forEach((w) => toast.warning(w))
      await refresh()
    } catch (e) {
      toast.error(
        e instanceof ApiError
          ? (Object.values(e.errors)[0]?.[0] ?? e.message)
          : t('app.error')
      )
    }
  }

  if (classes.data && sections.length === 0) {
    return <p className='text-muted-foreground'>{t('timetable.noSections')}</p>
  }

  return (
    <div className='flex flex-col gap-4'>
      <div className='grid gap-2 sm:max-w-xs'>
        <Label htmlFor='tt-section'>{t('timetable.section')}</Label>
        <Select value={section} onValueChange={setChosen}>
          <SelectTrigger id='tt-section' className='w-full'>
            <SelectValue placeholder={t('ui.choose')} />
          </SelectTrigger>
          <SelectContent>
            {sections.map((s) => (
              <SelectItem key={s.id} value={s.id}>
                {s.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      {week.isError && (
        <p className='text-muted-foreground'>
          {week.error instanceof ApiError ? week.error.message : t('app.error')}
        </p>
      )}

      {week.data && (
        <>
          {week.data.subjects.length > 0 && (
            <div className='flex flex-wrap gap-1'>
              {week.data.subjects.map((s) => (
                <Badge
                  key={s.id}
                  variant={
                    s.per_week && s.planned < s.per_week
                      ? 'outline'
                      : 'secondary'
                  }
                >
                  {s.name}: {s.planned}
                  {s.per_week ? `/${s.per_week}` : ''}
                </Badge>
              ))}
            </div>
          )}
          {canManage && (
            <p className='hidden text-xs text-muted-foreground sm:block'>
              {t('timetable.dragHelp')}
            </p>
          )}
          <WeekGrid
            week={week.data}
            show='teacher'
            editable={canManage}
            onAdd={(weekday, period) =>
              setEditing({ lesson: null, slot: { weekday, period: period.id } })
            }
            onEdit={(lesson) => setEditing({ lesson, slot: null })}
            onMove={
              canManage
                ? (lesson, weekday, period) =>
                    void move(lesson, weekday, period.id)
                : undefined
            }
          />
        </>
      )}

      {editing && week.data && (
        <LessonDialog
          week={week.data}
          lesson={editing.lesson}
          slot={editing.slot}
          onClose={() => setEditing(null)}
          onSaved={refresh}
        />
      )}
    </div>
  )
}
