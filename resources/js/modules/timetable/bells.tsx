import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, get, post, put } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { EntityDialog, type FieldValue } from '@/components/entity-dialog'
import { type PeriodRow, type Schedule, dayName } from './api'

interface Bells {
  data: Schedule[]
  weekend_days: number[]
  week_start: number
}

type Editing =
  | { kind: 'schedule'; schedule: Schedule | null }
  | { kind: 'period'; schedule: Schedule; period: PeriodRow | null }
  | { kind: 'delete-schedule'; schedule: Schedule }
  | { kind: 'delete-period'; period: PeriodRow }
  | null

/** Bell schedules: periods and breaks, and the school days that use each schedule. */
export function BellSchedules({ canManage }: { canManage: boolean }) {
  const { t, i18n } = useTranslation()
  const client = useQueryClient()
  const bells = useQuery({
    queryKey: ['timetable', 'bells'],
    queryFn: () => get<Bells>('/timetable/bells'),
  })
  const [editing, setEditing] = useState<Editing>(null)

  const refresh = () => client.invalidateQueries({ queryKey: ['timetable'] })
  const failed = (e: unknown) =>
    toast.error(e instanceof ApiError ? e.message : t('app.error'))

  if (!bells.data)
    return <p className='text-muted-foreground'>{t('app.loading')}</p>

  const order = Array.from(
    { length: 7 },
    (_, i) => (bells.data.week_start + i) % 7
  )
  const schoolDays = order.filter((d) => !bells.data.weekend_days.includes(d))
  const close = (o: boolean) => !o && setEditing(null)

  return (
    <div className='flex flex-col gap-4'>
      {canManage && (
        <Button
          className='self-start'
          onClick={() => setEditing({ kind: 'schedule', schedule: null })}
        >
          <Plus /> {t('timetable.addSchedule')}
        </Button>
      )}
      {bells.data.data.length === 0 && (
        <p className='text-muted-foreground'>{t('timetable.noSchedules')}</p>
      )}
      <div className='grid gap-4 md:grid-cols-2'>
        {bells.data.data.map((s) => (
          <Card key={s.id}>
            <CardHeader className='flex flex-row items-start justify-between gap-2'>
              <div>
                <CardTitle>{s.name}</CardTitle>
                <div className='mt-2 flex flex-wrap gap-1'>
                  {order
                    .filter((d) => s.weekdays.includes(d))
                    .map((d) => (
                      <Badge key={d} variant='secondary'>
                        {dayName(d, i18n.language, 'short')}
                      </Badge>
                    ))}
                </div>
              </div>
              {canManage && (
                <div className='flex'>
                  <Button
                    variant='ghost'
                    size='icon'
                    aria-label={t('timetable.editSchedule', { name: s.name })}
                    onClick={() =>
                      setEditing({ kind: 'schedule', schedule: s })
                    }
                  >
                    <Pencil />
                  </Button>
                  <Button
                    variant='ghost'
                    size='icon'
                    aria-label={t('timetable.deleteSchedule', { name: s.name })}
                    onClick={() =>
                      setEditing({ kind: 'delete-schedule', schedule: s })
                    }
                  >
                    <Trash2 />
                  </Button>
                </div>
              )}
            </CardHeader>
            <CardContent className='grid gap-2'>
              <ul className='divide-y rounded-md border'>
                {s.periods.map((p) => (
                  <li
                    key={p.id}
                    className='flex items-center justify-between gap-2 px-3 py-2'
                  >
                    <span className={p.is_break ? 'text-muted-foreground' : ''}>
                      {p.name}
                      <span className='text-muted-foreground'>
                        {' '}
                        · {p.starts_at}–{p.ends_at}
                      </span>
                    </span>
                    {canManage && (
                      <span className='flex'>
                        <Button
                          variant='ghost'
                          size='icon'
                          aria-label={t('timetable.editPeriod', {
                            name: p.name,
                          })}
                          onClick={() =>
                            setEditing({
                              kind: 'period',
                              schedule: s,
                              period: p,
                            })
                          }
                        >
                          <Pencil />
                        </Button>
                        <Button
                          variant='ghost'
                          size='icon'
                          aria-label={t('timetable.deletePeriod', {
                            name: p.name,
                          })}
                          onClick={() =>
                            setEditing({ kind: 'delete-period', period: p })
                          }
                        >
                          <Trash2 />
                        </Button>
                      </span>
                    )}
                  </li>
                ))}
                {s.periods.length === 0 && (
                  <li className='px-3 py-2 text-muted-foreground'>
                    {t('timetable.noPeriods')}
                  </li>
                )}
              </ul>
              {canManage && (
                <Button
                  variant='outline'
                  size='sm'
                  className='justify-self-start'
                  onClick={() =>
                    setEditing({ kind: 'period', schedule: s, period: null })
                  }
                >
                  <Plus /> {t('timetable.addPeriod')}
                </Button>
              )}
            </CardContent>
          </Card>
        ))}
      </div>

      <EntityDialog
        open={editing?.kind === 'schedule'}
        onOpenChange={close}
        title={
          editing?.kind === 'schedule' && editing.schedule
            ? editing.schedule.name
            : t('timetable.addSchedule')
        }
        description={t('timetable.scheduleHelp')}
        fields={[
          { name: 'name', label: t('timetable.scheduleName') },
          ...schoolDays.map((d) => ({
            name: `day${d}`,
            label: dayName(d, i18n.language),
            type: 'checkbox' as const,
          })),
        ]}
        initial={
          editing?.kind === 'schedule' && editing.schedule
            ? {
                name: editing.schedule.name,
                ...Object.fromEntries(
                  schoolDays.map((d) => [
                    `day${d}`,
                    editing.schedule?.weekdays.includes(d) ?? false,
                  ])
                ),
              }
            : {
                name: t('timetable.normalDay'),
                ...Object.fromEntries(
                  schoolDays.map((d) => [`day${d}`, false])
                ),
              }
        }
        submitText={t('app.save')}
        onSubmit={async (values: Record<string, FieldValue | null>) => {
          const body = {
            name: values.name,
            weekdays: schoolDays.filter((d) => values[`day${d}`] === true),
          }
          if (editing?.kind === 'schedule' && editing.schedule)
            await put(`/timetable/bells/${editing.schedule.id}`, body)
          else await post('/timetable/bells', body)
          await refresh()
        }}
      />
      <EntityDialog
        open={editing?.kind === 'period'}
        onOpenChange={close}
        title={
          editing?.kind === 'period' && editing.period
            ? editing.period.name
            : t('timetable.addPeriod')
        }
        fields={[
          { name: 'name', label: t('timetable.periodName') },
          { name: 'starts_at', label: t('timetable.startsAt'), type: 'time' },
          { name: 'ends_at', label: t('timetable.endsAt'), type: 'time' },
          { name: 'is_break', label: t('timetable.isBreak'), type: 'checkbox' },
        ]}
        initial={
          editing?.kind === 'period' && editing.period
            ? {
                name: editing.period.name,
                starts_at: editing.period.starts_at,
                ends_at: editing.period.ends_at,
                is_break: editing.period.is_break,
              }
            : { name: '', starts_at: '', ends_at: '', is_break: false }
        }
        submitText={t('app.save')}
        onSubmit={async (values) => {
          if (editing?.kind !== 'period') return
          if (editing.period)
            await put(`/timetable/periods/${editing.period.id}`, values)
          else
            await post(
              `/timetable/bells/${editing.schedule.id}/periods`,
              values
            )
          await refresh()
        }}
      />
      <ConfirmDialog
        open={
          editing?.kind === 'delete-schedule' ||
          editing?.kind === 'delete-period'
        }
        onOpenChange={close}
        title={
          editing?.kind === 'delete-schedule'
            ? t('timetable.deleteSchedule', { name: editing.schedule.name })
            : editing?.kind === 'delete-period'
              ? t('timetable.deletePeriod', { name: editing.period.name })
              : ''
        }
        desc={t('timetable.deleteBellText')}
        destructive
        confirmText={t('app.delete')}
        handleConfirm={() => {
          const e = editing
          setEditing(null)
          const path =
            e?.kind === 'delete-schedule'
              ? `/timetable/bells/${e.schedule.id}`
              : e?.kind === 'delete-period'
                ? `/timetable/periods/${e.period.id}`
                : null
          if (path) del(path).then(refresh).catch(failed)
        }}
      />
    </div>
  )
}
