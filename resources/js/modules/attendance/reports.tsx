import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight, Download } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, downloadFile } from '@/lib/api'
import {
  type MonthRef,
  monthBounds,
  monthOf,
  shiftMonth,
} from '@/lib/month-grid'
import { useCan, useSchoolFormat } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { cn } from '@/lib/utils'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { SchoolDateField } from '@/components/school-date-field'
import { attendanceApi, STATUS_COLORS } from './api'

function isoAdd(iso: string, days: number): string {
  const d = new Date(`${iso}T00:00:00Z`)
  d.setUTCDate(d.getUTCDate() + days)
  return d.toISOString().slice(0, 10)
}

/** Reports: a class's month for teachers and the office; the school's day for the office. */
export function AttendanceReports() {
  const can = useCan()
  return (
    <div className='grid gap-8'>
      <ClassMonth />
      {can('attendance.manage') && <SchoolDay />}
    </div>
  )
}

function ClassMonth() {
  const { t } = useTranslation()
  const school = useSchoolFormat()
  const dates = useDates()
  const sections = useQuery({
    queryKey: ['attendance', 'sections', 'reports'],
    queryFn: attendanceApi.sections,
  })
  const [section, setSection] = useState('')
  const [month, setMonth] = useState<MonthRef | null>(null)
  const chosen = section || sections.data?.data[0]?.id || ''
  const shown =
    month ??
    (sections.data ? monthOf(school.calendar, sections.data.today) : null)
  const bounds = shown ? monthBounds(school.calendar, shown) : null
  const from = bounds?.first ?? ''
  const to = bounds ? isoAdd(bounds.first, bounds.length - 1) : ''
  const report = useQuery({
    queryKey: ['attendance', 'month', chosen, from, to],
    queryFn: () => attendanceApi.month(chosen, from, to),
    enabled: chosen !== '' && from !== '',
  })

  if (!sections.data || !shown) return null
  if (sections.data.data.length === 0)
    return <p className='text-muted-foreground'>{t('attendance.noClasses')}</p>
  const data = report.data
  const dayNumber = (iso: string) => dates.day(iso).slice(0, 2)

  return (
    <section className='grid gap-3' aria-labelledby='month-title'>
      <h2 id='month-title' className='text-lg font-semibold'>
        {t('attendance.report.monthTitle')}
      </h2>
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='report-class'>{t('attendance.class')}</Label>
          <Select value={chosen} onValueChange={setSection}>
            <SelectTrigger id='report-class' className='w-48'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {sections.data.data.map((s) => (
                <SelectItem key={s.id} value={s.id}>
                  {s.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className='flex items-center gap-1'>
          <Button
            variant='outline'
            size='icon'
            aria-label={t('attendance.report.previous')}
            onClick={() => setMonth(shiftMonth(school.calendar, shown, -1))}
          >
            <ChevronLeft />
          </Button>
          <span className='min-w-40 text-center font-medium' aria-live='polite'>
            {dates.month(shown)}
          </span>
          <Button
            variant='outline'
            size='icon'
            aria-label={t('attendance.report.next')}
            onClick={() => setMonth(shiftMonth(school.calendar, shown, 1))}
          >
            <ChevronRight />
          </Button>
        </div>
        <Button
          variant='outline'
          disabled={!data}
          onClick={() =>
            void downloadFile(
              attendanceApi.monthCsvPath(chosen, from, to),
              `attendance-${from}.csv`
            ).catch((e: unknown) =>
              toast.error(e instanceof ApiError ? e.message : t('app.error'))
            )
          }
        >
          <Download />
          {t('attendance.report.csv')}
        </Button>
      </div>
      {data && data.days.length === 0 && (
        <p className='text-muted-foreground'>
          {t('attendance.report.noSchoolDays')}
        </p>
      )}
      {data && data.days.length > 0 && (
        <div className='overflow-x-auto rounded-md border'>
          <table className='w-full border-collapse text-sm'>
            <caption className='sr-only'>{`${data.section.label} · ${dates.month(shown)}`}</caption>
            <thead>
              <tr className='border-b'>
                <th
                  scope='col'
                  className='sticky left-0 bg-background p-2 text-left'
                >
                  {t('attendance.report.student')}
                </th>
                {data.days.map((d) => (
                  <th
                    key={d}
                    scope='col'
                    className='p-1 text-center font-normal text-muted-foreground tabular-nums'
                  >
                    <abbr title={dates.day(d)} className='no-underline'>
                      {dayNumber(d)}
                    </abbr>
                  </th>
                ))}
                <th scope='col' className='p-2 text-right'>
                  %
                </th>
              </tr>
            </thead>
            <tbody>
              {data.students.map((s) => (
                <tr key={s.id} className='border-b last:border-0'>
                  <th
                    scope='row'
                    className='sticky left-0 bg-background p-2 text-left font-medium whitespace-nowrap'
                  >
                    {s.name}
                  </th>
                  {data.days.map((d) => {
                    const cell = s.cells[d]
                    return (
                      <td key={d} className='p-0.5 text-center'>
                        {cell === 'out' ? (
                          <span
                            className='text-muted-foreground'
                            role='img'
                            aria-label={t('attendance.report.notInClass')}
                          >
                            –
                          </span>
                        ) : cell ? (
                          <span
                            className={cn(
                              'inline-flex size-6 items-center justify-center rounded text-xs font-semibold',
                              STATUS_COLORS[cell.color]
                            )}
                            role='img'
                            aria-label={t(`attendance.status.${cell.kind}`)}
                          >
                            {cell.code}
                          </span>
                        ) : (
                          <span
                            className='text-muted-foreground'
                            role='img'
                            aria-label={t('attendance.report.notTaken')}
                          >
                            ·
                          </span>
                        )}
                      </td>
                    )
                  })}
                  <td className='p-2 text-right tabular-nums'>
                    {s.totals.rate === null ? '' : s.totals.rate}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {data && data.students.length > 0 && (
        <p className='text-xs text-muted-foreground'>
          {t('attendance.report.rateHelp')}
        </p>
      )}
    </section>
  )
}

function SchoolDay() {
  const { t } = useTranslation()
  const [date, setDate] = useState('')
  const day = useQuery({
    queryKey: ['attendance', 'day', date],
    queryFn: () => attendanceApi.day(date || undefined),
  })
  const data = day.data

  return (
    <section className='grid gap-3' aria-labelledby='day-title'>
      <h2 id='day-title' className='text-lg font-semibold'>
        {t('attendance.report.dayTitle')}
      </h2>
      <div className='grid max-w-xs gap-1'>
        <Label htmlFor='report-day'>{t('attendance.date')}</Label>
        <SchoolDateField
          id='report-day'
          value={date || data?.date || ''}
          onChange={setDate}
        />
      </div>
      {data && !data.open && (
        <p className='text-muted-foreground'>
          {t('attendance.staffDay.closed')}
        </p>
      )}
      {data && data.open && (
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{t('attendance.class')}</TableHead>
              <TableHead>{t('attendance.report.classTeacher')}</TableHead>
              <TableHead>{t('attendance.report.state')}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {data.data.map((row) => (
              <TableRow key={row.section.id}>
                <TableCell className='font-medium'>
                  {row.section.label}
                </TableCell>
                <TableCell>{row.class_teacher ?? '—'}</TableCell>
                <TableCell>
                  {!row.open ? (
                    t('attendance.report.closedBranch')
                  ) : row.lessons ? (
                    t('attendance.report.lessons', row.lessons)
                  ) : row.taken && row.counts ? (
                    <span className='flex flex-wrap items-center gap-2'>
                      <Badge>{t('attendance.today.done')}</Badge>
                      {t('attendance.today.counts', row.counts)}
                    </span>
                  ) : (
                    <Badge variant='outline'>
                      {t('attendance.today.todo')}
                    </Badge>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}
    </section>
  )
}
