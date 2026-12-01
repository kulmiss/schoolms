import { useState } from 'react'
import { Plus, TriangleAlert } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { type Lesson, type PeriodRow, type Week, dayName } from './api'

interface Props {
  week: Week
  /** What a lesson card shows under the subject: the teacher (section view) or the section (teacher view). */
  show: 'teacher' | 'section'
  editable?: boolean
  onAdd?: (weekday: number, period: PeriodRow) => void
  onEdit?: (lesson: Lesson) => void
  /** Drag and drop (mouse): a lesson moved to another day or period. */
  onMove?: (lesson: Lesson, weekday: number, period: PeriodRow) => void
}

/**
 * A week: one column per school day, each with the periods of that day's bell schedule.
 * On phones one day is shown at a time.
 */
export function WeekGrid({
  week,
  show,
  editable = false,
  onAdd,
  onEdit,
  onMove,
}: Props) {
  const { t, i18n } = useTranslation()
  const today = new Date().getDay()
  const [phoneDay, setPhoneDay] = useState(
    week.days.some((d) => d.weekday === today)
      ? today
      : (week.days[0]?.weekday ?? 1)
  )
  const [dragging, setDragging] = useState<Lesson | null>(null)

  if (week.days.length === 0) {
    return <p className='text-muted-foreground'>{t('timetable.noDays')}</p>
  }

  const periodsOf = (weekday: number): PeriodRow[] => {
    const id = week.days.find((d) => d.weekday === weekday)?.schedule
    return week.schedules.find((s) => s.id === id)?.periods ?? []
  }
  const lessonsAt = (weekday: number, period: string) =>
    week.entries.filter((e) => e.weekday === weekday && e.period.id === period)

  /** One day's periods. On desktop each cell sits in the row of its period number, so rows line up across days. */
  const cells = (weekday: number, column: number | null) =>
    periodsOf(weekday).map((p, row) => {
      const place =
        column === null ? undefined : { gridColumn: column, gridRow: row + 2 }
      return p.is_break ? (
        <div
          key={`${weekday}-${p.id}`}
          style={place}
          className='self-center rounded-md bg-muted/60 px-2 py-1 text-center text-xs text-muted-foreground'
        >
          {p.name} · {p.starts_at}–{p.ends_at}
        </div>
      ) : (
        <div
          key={`${weekday}-${p.id}`}
          style={place}
          className={cn(
            'flex min-h-16 flex-col gap-1 rounded-md border p-1.5',
            dragging && 'border-dashed border-primary/60'
          )}
          onDragOver={(e) => {
            if (onMove && dragging) e.preventDefault()
          }}
          onDrop={(e) => {
            e.preventDefault()
            if (
              onMove &&
              dragging &&
              (dragging.weekday !== weekday || dragging.period.id !== p.id)
            ) {
              onMove(dragging, weekday, p)
            }
            setDragging(null)
          }}
        >
          <p className='text-[11px] text-muted-foreground'>
            {p.name} · {p.starts_at}–{p.ends_at}
          </p>
          {lessonsAt(weekday, p.id).map((l) => (
            <button
              key={l.id}
              type='button'
              draggable={Boolean(onMove)}
              onDragStart={() => setDragging(l)}
              onDragEnd={() => setDragging(null)}
              disabled={!editable}
              onClick={() => onEdit?.(l)}
              className={cn(
                'rounded bg-primary/10 px-2 py-1 text-start text-sm disabled:cursor-default',
                editable && 'hover:bg-primary/20'
              )}
            >
              <span className='flex items-center gap-1 font-medium'>
                {l.subject.name}
                {l.warnings && l.warnings.length > 0 && (
                  <TriangleAlert
                    className='size-3.5 text-amber-600'
                    role='img'
                    aria-label={l.warnings.join(' ')}
                  />
                )}
              </span>
              <span className='block truncate text-xs text-muted-foreground'>
                {show === 'teacher'
                  ? (l.teacher?.name ?? t('timetable.noTeacher'))
                  : l.section.name}
              </span>
            </button>
          ))}
          {editable && onAdd && (
            <Button
              variant='ghost'
              size='sm'
              className='mt-auto h-7 justify-start text-muted-foreground'
              aria-label={t('timetable.addAt', {
                day: dayName(weekday, i18n.language),
                period: p.name,
              })}
              onClick={() => onAdd(weekday, p)}
            >
              <Plus /> {t('timetable.add')}
            </Button>
          )}
        </div>
      )
    })

  return (
    <>
      <div className='sm:hidden'>
        <Select
          value={String(phoneDay)}
          onValueChange={(v) => setPhoneDay(Number(v))}
        >
          <SelectTrigger
            className='mb-3 w-full'
            aria-label={t('timetable.day')}
          >
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {week.days.map((d) => (
              <SelectItem key={d.weekday} value={String(d.weekday)}>
                {dayName(d.weekday, i18n.language)}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <div className='flex flex-col gap-2'>{cells(phoneDay, null)}</div>
      </div>
      {/* A long week on a narrow screen scrolls inside this box, never the whole page. */}
      <div className='hidden overflow-x-auto pb-1 sm:block'>
        <div
          className='grid gap-2'
          style={{
            gridTemplateColumns: `repeat(${week.days.length}, minmax(8rem, 1fr))`,
          }}
        >
          {week.days.map((d, i) => (
            <h3
              key={`h${d.weekday}`}
              style={{ gridColumn: i + 1, gridRow: 1 }}
              className='text-center text-sm font-semibold'
            >
              {dayName(d.weekday, i18n.language)}
            </h3>
          ))}
          {week.days.map((d, i) => cells(d.weekday, i + 1))}
        </div>
      </div>
    </>
  )
}
