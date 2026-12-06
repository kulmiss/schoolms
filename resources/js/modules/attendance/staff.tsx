import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { SchoolDateField } from '@/components/school-date-field'
import { attendanceApi } from './api'

/** The office: who checked in on a day, and when. */
export function StaffDay() {
  const { t } = useTranslation()
  const [date, setDate] = useState('')
  const day = useQuery({
    queryKey: ['attendance', 'staff-day', date],
    queryFn: () => attendanceApi.staffDay(date || undefined),
  })

  return (
    <div className='grid gap-4'>
      <div className='grid max-w-xs gap-1'>
        <Label htmlFor='staff-day'>{t('attendance.date')}</Label>
        <SchoolDateField
          id='staff-day'
          value={date || day.data?.date || ''}
          onChange={setDate}
        />
      </div>
      {day.data && !day.data.open && (
        <p className='text-muted-foreground'>
          {t('attendance.staffDay.closed')}
        </p>
      )}
      {day.data && (
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{t('attendance.staffDay.name')}</TableHead>
              <TableHead>{t('attendance.staffDay.in')}</TableHead>
              <TableHead>{t('attendance.staffDay.out')}</TableHead>
              <TableHead>{t('attendance.staffDay.how')}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {day.data.data.map((row) => (
              <TableRow key={row.id}>
                <TableCell className='font-medium'>{row.name}</TableCell>
                <TableCell className='tabular-nums'>
                  {row.in ?? (
                    <Badge variant='outline'>
                      {t('attendance.staffDay.notSeen')}
                    </Badge>
                  )}
                </TableCell>
                <TableCell className='tabular-nums'>{row.out ?? ''}</TableCell>
                <TableCell>
                  {row.method
                    ? t(`attendance.staffDay.method.${row.method}`)
                    : ''}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}
    </div>
  )
}

/** A staff member's own check-in, on the Today screen. */
export function MyCheckIn() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const mine = useQuery({
    queryKey: ['attendance', 'checkin'],
    queryFn: attendanceApi.myCheckIn,
  })
  const [busy, setBusy] = useState(false)

  if (!mine.data) return null
  const today = mine.data.today

  async function check(action: 'in' | 'out') {
    setBusy(true)
    try {
      const result = await attendanceApi.checkIn(action)
      client.setQueryData(['attendance', 'checkin'], {
        self_allowed: true,
        today: result.today,
      })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <h2>{t('attendance.checkin.title')}</h2>
        </CardTitle>
      </CardHeader>
      <CardContent className='flex flex-wrap items-center justify-between gap-3'>
        <p className='text-sm' aria-live='polite'>
          {today
            ? [
                t('attendance.checkin.inAt', { time: today.in }),
                today.out && t('attendance.checkin.outAt', { time: today.out }),
              ]
                .filter(Boolean)
                .join(' · ')
            : t('attendance.checkin.notYet')}
        </p>
        {!mine.data.self_allowed ? (
          <p className='text-sm text-muted-foreground'>
            {t('attendance.checkin.gateOnly')}
          </p>
        ) : !today ? (
          <Button disabled={busy} onClick={() => void check('in')}>
            {t('attendance.checkin.in')}
          </Button>
        ) : (
          !today.out && (
            <Button
              variant='outline'
              disabled={busy}
              onClick={() => void check('out')}
            >
              {t('attendance.checkin.out')}
            </Button>
          )
        )}
      </CardContent>
    </Card>
  )
}
