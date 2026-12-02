import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useDates } from '@/lib/use-dates'
import { cn } from '@/lib/utils'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { attendanceApi, STATUS_COLORS, type Totals } from './api'

export function TotalsLine({ totals }: { totals: Totals }) {
  const { t } = useTranslation()
  return (
    <span>
      {totals.rate === null
        ? t('attendance.report.noDays')
        : t('attendance.report.rate', { rate: totals.rate })}
      {' · '}
      {t('attendance.counts', { ...totals })}
    </span>
  )
}

/** A student's attendance (a tab on the student profile, added by this module). */
export function StudentAttendance({ id }: { id: string }) {
  const { t } = useTranslation()
  const dates = useDates()
  const [year, setYear] = useState('')
  const data = useQuery({
    queryKey: ['attendance', 'student', id, year],
    queryFn: () => attendanceApi.student(id, year || undefined),
  })

  if (!data.data) return null
  const report = data.data.report
  if (!report)
    return (
      <p className='text-muted-foreground'>{t('attendance.report.nothing')}</p>
    )

  return (
    <div className='grid gap-4'>
      {data.data.years.length > 1 && (
        <div className='grid max-w-xs gap-1'>
          <Label htmlFor='attendance-year'>{t('attendance.report.year')}</Label>
          <Select value={report.year.id} onValueChange={setYear}>
            <SelectTrigger id='attendance-year'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {data.data.years.map((y) => (
                <SelectItem key={y.id} value={y.id}>
                  {y.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      )}
      <Card>
        <CardHeader>
          <CardTitle>
            <h2>{report.year.name}</h2>
          </CardTitle>
        </CardHeader>
        <CardContent className='grid gap-2 text-sm'>
          <p className='text-base font-medium'>
            <TotalsLine totals={report.totals} />
          </p>
          {report.terms.map((term) => (
            <p key={term.name}>
              <span className='font-medium'>{term.name}: </span>
              <TotalsLine totals={term.totals} />
            </p>
          ))}
          <p className='text-xs text-muted-foreground'>
            {t('attendance.report.rateHelp')}
          </p>
        </CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle>
            <h2>{t('attendance.report.missed')}</h2>
          </CardTitle>
        </CardHeader>
        <CardContent>
          {report.days.length === 0 ? (
            <p className='text-sm text-muted-foreground'>
              {t('attendance.report.noneMissed')}
            </p>
          ) : (
            <ul className='divide-y'>
              {report.days.map((d) => (
                <li
                  key={d.date}
                  className='flex flex-wrap items-center gap-3 py-2 text-sm'
                >
                  <span
                    className={cn(
                      'inline-flex size-7 items-center justify-center rounded font-semibold',
                      STATUS_COLORS[d.color]
                    )}
                    aria-hidden
                  >
                    {d.code}
                  </span>
                  <span className='w-28 tabular-nums'>{dates.day(d.date)}</span>
                  <span className='font-medium'>{d.name}</span>
                  {d.note && (
                    <span className='text-muted-foreground'>{d.note}</span>
                  )}
                </li>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>
    </div>
  )
}
