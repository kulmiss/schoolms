import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useParams } from '@tanstack/react-router'
import { ArrowLeft, Download } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { formatMoney } from '@/lib/money'
import { useCan } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { cn } from '@/lib/utils'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { childApi, type ParentExam, portalApi } from './api'

export function Page({
  title,
  children,
}: {
  title: string
  children: React.ReactNode
}) {
  const { t } = useTranslation()
  const can = useCan()
  // Parents go back to their children; students to their own page.
  const parent = can('portal.view')
  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4'>
        <Link
          to={parent ? '/portal' : '/portal/me'}
          className='flex w-fit items-center gap-1 text-sm text-muted-foreground hover:underline'
        >
          <ArrowLeft className='size-4' aria-hidden />{' '}
          {parent ? t('portal.title') : t('portal.meTitle')}
        </Link>
        <h1 className='text-2xl font-semibold'>{title}</h1>
        {children}
      </Main>
    </>
  )
}

/** /portal/fees/:id — what one child owes, and the receipts. */
export function FeesPage() {
  const { id } = useParams({ from: '/_authenticated/portal/fees/$id' })
  const { t, i18n } = useTranslation()
  const dates = useDates()
  const data = useQuery({
    queryKey: ['portal', 'fees', id],
    queryFn: () => childApi.fees(id),
  }).data
  const money = (amount: string) =>
    data ? formatMoney(amount, data.currency, i18n.language) : amount

  return (
    <Page title={t('portal.fees.title')}>
      {data && (
        <div className='grid max-w-4xl min-w-0 gap-4'>
          <p>
            {t('portal.fees.owed', {
              name: data.name,
              amount: money(data.owed),
            })}
          </p>
          <div className='overflow-x-auto rounded-md border'>
            <Table aria-label={t('portal.fees.charges')}>
              <TableHeader>
                <TableRow>
                  <TableHead>{t('portal.fees.what')}</TableHead>
                  <TableHead>{t('portal.fees.due')}</TableHead>
                  <TableHead className='text-end'>
                    {t('portal.fees.amount')}
                  </TableHead>
                  <TableHead className='text-end'>
                    {t('portal.fees.paid')}
                  </TableHead>
                  <TableHead className='text-end'>
                    {t('portal.fees.left')}
                  </TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {data.charges.map((c, i) => (
                  <TableRow key={i}>
                    <TableCell className='whitespace-normal'>
                      {c.description}{' '}
                      {c.late && (
                        <Badge variant='destructive'>
                          {t('portal.fees.late')}
                        </Badge>
                      )}
                    </TableCell>
                    <TableCell>{dates.day(c.due_on)}</TableCell>
                    <TableCell className='text-end tabular-nums'>
                      {money(c.amount)}
                    </TableCell>
                    <TableCell className='text-end tabular-nums'>
                      {money(c.paid)}
                    </TableCell>
                    <TableCell className='text-end font-medium tabular-nums'>
                      {money(c.balance)}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
          <h2 className='font-medium'>{t('portal.fees.receipts')}</h2>
          {data.payments.length === 0 && (
            <p className='text-muted-foreground'>
              {t('portal.fees.noReceipts')}
            </p>
          )}
          <ul className='grid gap-2' aria-label={t('portal.fees.receipts')}>
            {data.payments.map((p) => (
              <li
                key={p.id}
                className='flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm'
              >
                <span className={cn(p.voided && 'line-through')}>
                  {p.receipt_no} · {dates.day(p.paid_on)} · {money(p.amount)}
                </span>
                {p.voided ? (
                  <Badge variant='secondary'>{t('portal.fees.voided')}</Badge>
                ) : (
                  <Button
                    size='sm'
                    variant='outline'
                    onClick={() =>
                      void childApi
                        .receipt(id, p.id, `${p.receipt_no}.pdf`)
                        .catch(() => toast.error(t('app.error')))
                    }
                  >
                    <Download aria-hidden /> {t('portal.fees.receipt')}
                  </Button>
                )}
              </li>
            ))}
          </ul>
        </div>
      )}
    </Page>
  )
}

/** A one-line chart of the averages, exam after exam (one series: no legend). */
export function AverageChart({ exams }: { exams: ParentExam[] }) {
  const { t } = useTranslation()
  const [hover, setHover] = useState<number | null>(null)
  const points = exams.filter((e) => e.average !== null)
  if (points.length < 2) return null
  const width = 600
  const height = 220
  const pad = { left: 36, right: 16, top: 16, bottom: 28 }
  const x = (i: number) =>
    pad.left + (i * (width - pad.left - pad.right)) / (points.length - 1)
  const y = (v: number) =>
    pad.top + ((100 - v) * (height - pad.top - pad.bottom)) / 100
  const path = points
    .map((e, i) => `${i === 0 ? 'M' : 'L'}${x(i)},${y(e.average ?? 0)}`)
    .join(' ')
  const shown = hover === null ? null : points[hover]

  return (
    <figure className='grid gap-2'>
      <figcaption className='text-sm font-medium'>
        {t('portal.results.chart')}
      </figcaption>
      <div className='relative'>
        <svg
          viewBox={`0 0 ${width} ${height}`}
          className='h-auto w-full'
          role='img'
          aria-label={t('portal.results.chart')}
          onMouseLeave={() => setHover(null)}
        >
          {[0, 50, 100].map((v) => (
            <g key={v}>
              <line
                x1={pad.left}
                x2={width - pad.right}
                y1={y(v)}
                y2={y(v)}
                className='stroke-border'
                strokeWidth={1}
              />
              <text
                x={pad.left - 6}
                y={y(v) + 4}
                textAnchor='end'
                className='fill-muted-foreground text-[11px]'
              >
                {v}%
              </text>
            </g>
          ))}
          <path
            d={path}
            fill='none'
            className='stroke-primary'
            strokeWidth={2}
            strokeLinejoin='round'
          />
          {points.map((e, i) => (
            <g key={e.id}>
              <circle
                cx={x(i)}
                cy={y(e.average ?? 0)}
                r={5}
                className='fill-primary stroke-background'
                strokeWidth={2}
              />
              {/* Bigger than the mark: easy to hover or tap. */}
              <circle
                cx={x(i)}
                cy={y(e.average ?? 0)}
                r={16}
                fill='transparent'
                onMouseEnter={() => setHover(i)}
                onClick={() => setHover(i)}
              />
              <text
                x={x(i)}
                y={height - 8}
                textAnchor={
                  i === 0 ? 'start' : i === points.length - 1 ? 'end' : 'middle'
                }
                className='fill-muted-foreground text-[11px]'
              >
                {e.name}
              </text>
            </g>
          ))}
        </svg>
        {shown && hover !== null && (
          <div
            className='pointer-events-none absolute rounded-md border bg-popover px-2 py-1 text-xs shadow-sm'
            style={{
              left: `${(x(hover) / width) * 100}%`,
              top: `${(y(shown.average ?? 0) / height) * 100}%`,
              transform: 'translate(-50%, -130%)',
            }}
            role='status'
          >
            {shown.name}: {shown.average?.toFixed(1)}%
            {shown.grade ? ` · ${shown.grade}` : ''}
          </div>
        )}
      </div>
    </figure>
  )
}

/** /portal/results/:id — published results of this year, a chart, and report cards. */
export function ResultsPage() {
  const { id } = useParams({ from: '/_authenticated/portal/results/$id' })
  const { t } = useTranslation()
  const data = useQuery({
    queryKey: ['portal', 'results', id],
    queryFn: () => childApi.results(id),
  }).data

  return (
    <Page title={t('portal.results.title')}>
      {data?.held && (
        <p className='text-destructive'>{t('portal.results.held')}</p>
      )}
      {data && !data.held && (
        <div className='grid max-w-4xl min-w-0 gap-4'>
          {data.exams.length === 0 && (
            <p className='text-muted-foreground'>{t('portal.results.none')}</p>
          )}
          <AverageChart exams={data.exams} />
          {data.exams.map((exam) => (
            <section
              key={exam.id}
              className='grid min-w-0 gap-2 rounded-lg border p-4'
              aria-label={exam.name}
            >
              <h2 className='font-medium'>
                {exam.name}
                {exam.term && (
                  <span className='text-muted-foreground'> · {exam.term}</span>
                )}
              </h2>
              <p className='text-sm'>
                {exam.average !== null &&
                  t('portal.results.average', {
                    value: exam.average.toFixed(1),
                    grade: exam.grade ?? '',
                  })}
                {exam.rank !== null &&
                  ` · ${t('portal.results.position', { rank: exam.rank })}`}
              </p>
              <div className='overflow-x-auto'>
                <Table
                  aria-label={t('portal.results.subjects', { exam: exam.name })}
                >
                  <TableHeader>
                    <TableRow>
                      <TableHead>{t('portal.results.subject')}</TableHead>
                      <TableHead className='text-end'>%</TableHead>
                      <TableHead>{t('portal.results.grade')}</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {exam.subjects.map((s) => (
                      <TableRow key={s.name}>
                        <TableCell>{s.name}</TableCell>
                        <TableCell className='text-end tabular-nums'>
                          {s.percent === null ? '—' : s.percent.toFixed(1)}
                        </TableCell>
                        <TableCell
                          className={cn(s.pass === false && 'text-destructive')}
                        >
                          {s.grade ?? '—'}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            </section>
          ))}
          {data.report_cards.length > 0 && (
            <section className='grid gap-2'>
              <h2 className='font-medium'>{t('portal.results.cards')}</h2>
              <ul className='grid gap-2'>
                {data.report_cards.map((c) => (
                  <li key={c.id}>
                    <Button
                      variant='outline'
                      onClick={() =>
                        void childApi
                          .reportCard(id, c.id, `${c.period}.pdf`)
                          .catch(() => toast.error(t('app.error')))
                      }
                    >
                      <Download aria-hidden />{' '}
                      {t('portal.results.card', { period: c.period })}
                    </Button>
                  </li>
                ))}
              </ul>
            </section>
          )}
        </div>
      )}
    </Page>
  )
}

/** /portal/attendance/:id — one month of attendance. */
export function AttendancePage() {
  const { id } = useParams({ from: '/_authenticated/portal/attendance/$id' })
  const { t } = useTranslation()
  const dates = useDates()
  const [month, setMonth] = useState<string | null>(null)
  const data = useQuery({
    queryKey: ['portal', 'attendance', id, month],
    queryFn: () => childApi.attendance(id, month),
  }).data

  return (
    <Page title={t('portal.attendance.title')}>
      <div className='grid w-fit gap-1'>
        <Label htmlFor='portal-month'>{t('portal.attendance.month')}</Label>
        <Input
          id='portal-month'
          type='month'
          value={month ?? data?.month ?? ''}
          onChange={(e) => e.target.value !== '' && setMonth(e.target.value)}
        />
      </div>
      {data && (
        <div className='grid max-w-2xl gap-3'>
          <p className='text-sm'>
            {t('portal.attendance.totals', {
              present: data.totals.present,
              absent: data.totals.absent,
              late: data.totals.late,
              excused: data.totals.excused,
            })}
          </p>
          {data.days.length === 0 ? (
            <p className='text-muted-foreground'>
              {t('portal.attendance.none')}
            </p>
          ) : (
            <ul
              className='grid gap-1'
              aria-label={t('portal.attendance.title')}
            >
              {data.days.map((d) => (
                <li
                  key={d.date}
                  className='flex justify-between gap-2 rounded-md border px-3 py-1 text-sm'
                >
                  <span>{dates.day(d.date)}</span>
                  <span
                    className={cn(
                      'font-medium',
                      (d.kind === 'absent' || d.kind === 'late') &&
                        'text-destructive'
                    )}
                  >
                    {d.name}
                  </span>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </Page>
  )
}

/** /portal/timetable/:id — one student's week (electives they do not take left out). */
export function TimetablePage() {
  const { id } = useParams({ from: '/_authenticated/portal/timetable/$id' })
  const { t } = useTranslation()
  const days = useQuery({
    queryKey: ['portal', 'week', id],
    queryFn: () => portalApi.week(id),
  }).data?.days

  return (
    <Page title={t('portal.week.title')}>
      {days && days.every((d) => d.lessons.length === 0) && (
        <p className='text-muted-foreground'>{t('portal.week.none')}</p>
      )}
      <div className='grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3'>
        {days
          ?.filter((d) => d.lessons.length > 0)
          .map((d) => (
            <section
              key={d.weekday}
              className='grid min-w-0 content-start gap-2 rounded-lg border p-3'
              aria-label={t(`portal.week.days.${d.weekday}`)}
            >
              <h2 className='font-medium'>
                {t(`portal.week.days.${d.weekday}`)}
              </h2>
              <ol className='grid gap-1 text-sm'>
                {d.lessons.map((l, i) => (
                  <li
                    key={i}
                    className='flex flex-wrap justify-between gap-x-3'
                  >
                    <span className='text-muted-foreground tabular-nums'>
                      {l.starts_at}–{l.ends_at}
                    </span>
                    <span className='font-medium [overflow-wrap:anywhere]'>
                      {l.subject}
                      {l.teacher && (
                        <span className='font-normal text-muted-foreground'>
                          {' '}
                          · {l.teacher}
                        </span>
                      )}
                    </span>
                  </li>
                ))}
              </ol>
            </section>
          ))}
      </div>
    </Page>
  )
}
