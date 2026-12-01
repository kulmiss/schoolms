import { useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight, Pencil, Plus, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, get, post, put } from '@/lib/api'
import { zonedParts } from '@/lib/dates'
import { type MonthRef, monthGrid, monthOf, shiftMonth } from '@/lib/month-grid'
import { useCan, useSchoolFormat } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { cn } from '@/lib/utils'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { EntityDialog, type FieldValue } from '@/components/entity-dialog'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'

interface Holiday {
  id: string
  name: string
  starts_on: string
  ends_on: string
  branch: { id: string; name: string } | null
}

interface CalEvent {
  id: string
  title: string
  description: string | null
  starts_on: string
  ends_on: string
  starts_at: string | null
  ends_at: string | null
  audience: string
  branch: { id: string; name: string } | null
}

const AUDIENCES = ['everyone', 'staff', 'parents', 'students']

const pad = (n: number, w = 2) => String(n).padStart(w, '0')

type Editing =
  | { kind: 'holiday'; item?: Holiday }
  | { kind: 'event'; item?: CalEvent }
  | null

export function CalendarPage() {
  const { t, i18n } = useTranslation()
  const school = useSchoolFormat()
  const { day: formatDay } = useDates()
  const can = useCan()
  const canManage = can('calendar.manage')
  const client = useQueryClient()

  const today = useMemo(() => {
    const p = zonedParts(new Date().toISOString(), school.timezone)
    return `${pad(p.year, 4)}-${pad(p.month)}-${pad(p.day)}`
  }, [school.timezone])
  const [month, setMonth] = useState<MonthRef>(() =>
    monthOf(school.calendar, today)
  )
  const [editing, setEditing] = useState<Editing>(null)
  const [deleting, setDeleting] = useState<Editing>(null)

  const grid = monthGrid(school.calendar, month, school.week_start)
  const from = grid[0]?.iso ?? today
  const to = grid.at(-1)?.iso ?? today

  const data = useQuery({
    queryKey: ['calendar', from, to],
    queryFn: () =>
      get<{ holidays: Holiday[]; events: CalEvent[] }>(
        `/calendar?from=${from}&to=${to}`
      ),
  })
  const branches = useQuery({
    queryKey: ['branches'],
    queryFn: () => get<{ data: { id: string; name: string }[] }>('/branches'),
    enabled: canManage && can('branches.manage'),
  })

  const holidays = data.data?.holidays ?? []
  const events = data.data?.events ?? []
  const covers = (x: { starts_on: string; ends_on: string }, iso: string) =>
    x.starts_on <= iso && x.ends_on >= iso

  const monthNames =
    school.calendar === 'ethiopian'
      ? (t('ethiopian.months', { returnObjects: true }) as string[])
      : Array.from({ length: 12 }, (_, i) =>
          new Intl.DateTimeFormat(i18n.language, {
            month: 'long',
            timeZone: 'UTC',
          }).format(new Date(Date.UTC(2026, i, 15)))
        )
  const title = `${monthNames[month.month - 1] ?? ''} ${month.year}${school.calendar === 'ethiopian' ? ` ${t('dates.ec')}` : ''}`
  const weekdays = Array.from({ length: 7 }, (_, i) => {
    const wd = (school.week_start + i) % 7
    // 4 Jan 2026 was a Sunday.
    return {
      wd,
      name: new Intl.DateTimeFormat(i18n.language, {
        weekday: 'short',
        timeZone: 'UTC',
      }).format(new Date(Date.UTC(2026, 0, 4 + wd))),
    }
  })

  const range = (x: { starts_on: string; ends_on: string }) =>
    x.starts_on === x.ends_on
      ? formatDay(x.starts_on)
      : `${formatDay(x.starts_on)} – ${formatDay(x.ends_on)}`
  const branchOptions = (branches.data?.data ?? []).map((b) => ({
    value: b.id,
    label: b.name,
  }))

  async function save(values: Record<string, FieldValue | null>) {
    if (!editing) return
    const base =
      editing.kind === 'holiday' ? '/calendar/holidays' : '/calendar/events'
    await (editing.item
      ? put(`${base}/${editing.item.id}`, values)
      : post(base, values))
    toast.success(t('app.saved'))
    await client.invalidateQueries({ queryKey: ['calendar'] })
  }

  async function remove(target: Editing) {
    if (!target?.item) return
    try {
      await del(
        `/calendar/${target.kind === 'holiday' ? 'holidays' : 'events'}/${target.item.id}`
      )
      toast.success(t('recycle.moved', { days: 30 }))
      await client.invalidateQueries({ queryKey: ['calendar'] })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    }
  }

  const inMonth = (x: { starts_on: string; ends_on: string }) =>
    grid.some((d) => d.inMonth && covers(x, d.iso))

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('calendar.title')}
          description={t('calendar.description')}
          actions={
            canManage && (
              <div className='flex flex-wrap gap-2'>
                <Button
                  variant='outline'
                  onClick={() => setEditing({ kind: 'holiday' })}
                >
                  <Plus /> {t('calendar.addHoliday')}
                </Button>
                <Button onClick={() => setEditing({ kind: 'event' })}>
                  <Plus /> {t('calendar.addEvent')}
                </Button>
              </div>
            )
          }
        />
        <div className='flex items-center justify-between gap-2'>
          <Button
            variant='outline'
            size='icon'
            aria-label={t('calendar.previous')}
            onClick={() => setMonth(shiftMonth(school.calendar, month, -1))}
          >
            <ChevronLeft className='rtl:rotate-180' />
          </Button>
          <div className='flex items-center gap-2'>
            <h2 className='text-lg font-semibold' aria-live='polite'>
              {title}
            </h2>
            <Button
              variant='ghost'
              size='sm'
              onClick={() => setMonth(monthOf(school.calendar, today))}
            >
              {t('calendar.today')}
            </Button>
          </div>
          <Button
            variant='outline'
            size='icon'
            aria-label={t('calendar.next')}
            onClick={() => setMonth(shiftMonth(school.calendar, month, 1))}
          >
            <ChevronRight className='rtl:rotate-180' />
          </Button>
        </div>

        {/* Visual month view. Screen readers use the "This month" list below, which holds the same items. */}
        <div className='overflow-hidden rounded-md border' aria-hidden='true'>
          <div className='grid grid-cols-7 border-b bg-muted/50 text-center text-xs font-medium'>
            {weekdays.map((w) => (
              <div key={w.wd} className='py-2'>
                {w.name}
              </div>
            ))}
          </div>
          <div className='grid grid-cols-7'>
            {grid.map((d) => {
              const dayHolidays = holidays.filter((h) => covers(h, d.iso))
              const dayEvents = events.filter((e) => covers(e, d.iso))
              const weekend = school.weekend_days.includes(d.weekday)
              return (
                <div
                  key={d.iso}
                  className={cn(
                    'min-h-16 border-e border-b p-1 text-xs sm:min-h-24',
                    !d.inMonth && 'text-muted-foreground/60',
                    (weekend || dayHolidays.length > 0) && 'bg-muted/40'
                  )}
                >
                  <div
                    className={cn(
                      'mb-1 flex size-6 items-center justify-center rounded-full',
                      d.iso === today && 'bg-primary text-primary-foreground'
                    )}
                  >
                    {d.day}
                  </div>
                  <div className='hidden space-y-0.5 sm:block'>
                    {dayHolidays.map((h) => (
                      <p
                        key={h.id}
                        className='truncate rounded bg-destructive/10 px-1 text-destructive'
                      >
                        {h.name}
                      </p>
                    ))}
                    {dayEvents.map((e) => (
                      <p
                        key={e.id}
                        className='truncate rounded bg-primary/10 px-1 text-primary'
                      >
                        {e.starts_at && d.iso === e.starts_on
                          ? `${e.starts_at} `
                          : ''}
                        {e.title}
                      </p>
                    ))}
                  </div>
                  {/* Phones: dots only; the list below has the details. */}
                  <div className='flex gap-0.5 sm:hidden'>
                    {dayHolidays.length > 0 && (
                      <span className='size-1.5 rounded-full bg-destructive' />
                    )}
                    {dayEvents.length > 0 && (
                      <span className='size-1.5 rounded-full bg-primary' />
                    )}
                  </div>
                </div>
              )
            })}
          </div>
        </div>

        <section className='space-y-2'>
          <h3 className='font-semibold'>{t('calendar.thisMonth')}</h3>
          {data.isSuccess &&
            !holidays.some(inMonth) &&
            !events.some(inMonth) && (
              <p className='text-sm text-muted-foreground'>
                {t('calendar.empty')}
              </p>
            )}
          <ul className='divide-y rounded-md border'>
            {holidays.filter(inMonth).map((h) => (
              <li
                key={h.id}
                className='flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm'
              >
                <span className='flex flex-wrap items-center gap-2'>
                  <Badge variant='destructive'>{t('calendar.holiday')}</Badge>
                  <span className='font-medium'>{h.name}</span>
                  <span className='text-muted-foreground'>{range(h)}</span>
                  {h.branch && (
                    <span className='text-muted-foreground'>
                      · {h.branch.name}
                    </span>
                  )}
                </span>
                {canManage && (
                  <RowActions
                    name={h.name}
                    onEdit={() => setEditing({ kind: 'holiday', item: h })}
                    onDelete={() => setDeleting({ kind: 'holiday', item: h })}
                  />
                )}
              </li>
            ))}
            {events.filter(inMonth).map((e) => (
              <li
                key={e.id}
                className='flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm'
              >
                <span className='flex flex-wrap items-center gap-2'>
                  <Badge variant='secondary'>
                    {t(`calendar.audiences.${e.audience}`)}
                  </Badge>
                  <span className='font-medium'>{e.title}</span>
                  <span className='text-muted-foreground'>
                    {range(e)}
                    {e.starts_at && ` · ${e.starts_at}–${e.ends_at}`}
                  </span>
                  {e.branch && (
                    <span className='text-muted-foreground'>
                      · {e.branch.name}
                    </span>
                  )}
                </span>
                {canManage && (
                  <RowActions
                    name={e.title}
                    onEdit={() => setEditing({ kind: 'event', item: e })}
                    onDelete={() => setDeleting({ kind: 'event', item: e })}
                  />
                )}
              </li>
            ))}
          </ul>
        </section>
      </Main>

      <EntityDialog
        open={editing !== null}
        onOpenChange={(o) => !o && setEditing(null)}
        title={
          editing?.kind === 'holiday'
            ? editing.item
              ? t('calendar.editHoliday')
              : t('calendar.addHoliday')
            : editing?.item
              ? t('calendar.editEvent')
              : t('calendar.addEvent')
        }
        description={
          editing?.kind === 'holiday' ? t('calendar.holidayHint') : undefined
        }
        fields={
          editing?.kind === 'holiday'
            ? [
                { name: 'name', label: t('calendar.name') },
                {
                  name: 'starts_on',
                  label: t('academic.startsOn'),
                  type: 'date',
                },
                { name: 'ends_on', label: t('academic.endsOn'), type: 'date' },
                ...(branchOptions.length
                  ? [
                      {
                        name: 'branch',
                        label: t('calendar.branch'),
                        noneLabel: t('calendar.allBranches'),
                        type: 'select' as const,
                        optional: true,
                        options: branchOptions,
                      },
                    ]
                  : []),
              ]
            : [
                { name: 'title', label: t('calendar.eventTitle') },
                {
                  name: 'starts_on',
                  label: t('academic.startsOn'),
                  type: 'date',
                },
                { name: 'ends_on', label: t('academic.endsOn'), type: 'date' },
                {
                  name: 'starts_at',
                  label: t('calendar.startsAt'),
                  type: 'time',
                  hint: t('calendar.timeHint'),
                },
                { name: 'ends_at', label: t('calendar.endsAt'), type: 'time' },
                {
                  name: 'audience',
                  label: t('calendar.audience'),
                  type: 'select',
                  options: AUDIENCES.map((a) => ({
                    value: a,
                    label: t(`calendar.audiences.${a}`),
                  })),
                },
                ...(branchOptions.length
                  ? [
                      {
                        name: 'branch',
                        label: t('calendar.branch'),
                        noneLabel: t('calendar.allBranches'),
                        type: 'select' as const,
                        optional: true,
                        options: branchOptions,
                      },
                    ]
                  : []),
                {
                  name: 'description',
                  label: t('calendar.details'),
                  type: 'textarea',
                },
              ]
        }
        initial={initialValues(editing, today)}
        onSubmit={save}
      />
      <ConfirmDialog
        open={deleting !== null}
        onOpenChange={(o) => !o && setDeleting(null)}
        title={t('academic.delete')}
        desc={t('academic.deleteNamed', {
          name:
            deleting?.kind === 'holiday'
              ? deleting.item?.name
              : deleting?.item?.title,
        })}
        confirmText={t('academic.delete')}
        destructive
        handleConfirm={() => {
          const target = deleting
          setDeleting(null)
          void remove(target)
        }}
      />
    </>
  )
}

function RowActions({
  name,
  onEdit,
  onDelete,
}: {
  name: string
  onEdit: () => void
  onDelete: () => void
}) {
  const { t } = useTranslation()
  return (
    <span className='flex gap-1'>
      <Button
        size='sm'
        variant='ghost'
        aria-label={t('academic.editNamed', { name })}
        onClick={onEdit}
      >
        <Pencil />
      </Button>
      <Button
        size='sm'
        variant='ghost'
        aria-label={t('academic.deleteNamedShort', { name })}
        onClick={onDelete}
      >
        <Trash2 />
      </Button>
    </span>
  )
}

function initialValues(
  editing: Editing,
  today: string
): Record<string, FieldValue> {
  if (editing?.kind === 'holiday') {
    const h = editing.item
    return {
      name: h?.name ?? '',
      starts_on: h?.starts_on ?? today,
      ends_on: h?.ends_on ?? today,
      branch: h?.branch?.id ?? '',
    }
  }
  const e = editing?.item
  return {
    title: e?.title ?? '',
    starts_on: e?.starts_on ?? today,
    ends_on: e?.ends_on ?? today,
    starts_at: e?.starts_at ?? '',
    ends_at: e?.ends_at ?? '',
    audience: e?.audience ?? 'everyone',
    branch: e?.branch?.id ?? '',
    description: e?.description ?? '',
  }
}
