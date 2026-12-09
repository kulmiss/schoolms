import { Link } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { formatDay } from '@/lib/dates'
import { useSchoolFormat } from '@/lib/session'
import { cn } from '@/lib/utils'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import {
  ChartOrTable,
  ChartTable,
  Legend,
} from '@/components/charts/chart-parts'
import {
  useValueFormat,
  type Series,
  type Unit,
} from '@/components/charts/chart-utils'
import { ColumnChart } from '@/components/charts/column-chart'
import { LineChart } from '@/components/charts/line-chart'
import { RowBars } from '@/components/charts/row-bars'

type Tone = 'good' | 'bad' | 'warn' | 'muted'

export type StatItem = {
  label: string
  value: number | null
  of?: number
  unit: Unit
  tone?: Tone
  link?: string
}

export type ChartData = {
  kind: 'line' | 'bar'
  unit: Unit
  label_type: 'day' | 'month' | 'text'
  labels: string[]
  series: { key: string; label: string; values: (number | null)[] }[]
  stacked?: boolean
}

export type InsightRow = {
  label: string
  params: Record<string, string | number>
  tone: Tone
  link?: string
}

export type Widget =
  | { key: string; kind: 'list'; title: string; rows: InsightRow[] }
  | {
      key: string
      kind: 'stats'
      title: string
      items: StatItem[]
      closed?: boolean
      chart?: ChartData
    }
  | ({
      key: string
      title: string
      subtitle?: string
      link?: string
    } & ChartData)

const TONES: Record<Tone, string> = {
  good: 'text-emerald-700 dark:text-emerald-400',
  bad: 'text-destructive',
  warn: 'text-amber-700 dark:text-amber-400',
  muted: 'text-muted-foreground',
}

/** Labels of a chart in the school's way: days in its calendar and format, months like the finance report. */
function useLabels() {
  const { i18n } = useTranslation()
  const school = useSchoolFormat()
  const day = (iso: string) => {
    const [year, month, d] = iso.split('-').map(Number) as [
      number,
      number,
      number,
    ]
    return formatDay(
      { year, month, day: d },
      school.date_format,
      school.calendar
    )
  }
  const month = (ym: string, style: 'short' | 'long') =>
    new Intl.DateTimeFormat(i18n.language, {
      month: style,
      year: style === 'short' ? '2-digit' : 'numeric',
      timeZone: 'UTC',
    }).format(new Date(`${ym}-01T00:00:00Z`))
  return (type: ChartData['label_type'], labels: string[]) => {
    if (type === 'day') {
      const full = labels.map(day)
      // Without the year under the chart.
      const cut = (s: string) =>
        school.date_format === 'YYYY-MM-DD' ? s.slice(5) : s.slice(0, 5)
      return { full, axis: full.map(cut) }
    }
    if (type === 'month') {
      return {
        full: labels.map((m) => month(m, 'long')),
        axis: labels.map((m) => month(m, 'short')),
      }
    }
    return { full: labels, axis: labels }
  }
}

function ChartView({
  data,
  title,
  currency,
}: {
  data: ChartData
  title: string
  currency: string
}) {
  const { t } = useTranslation()
  const labelsFor = useLabels()
  const { full: format, short } = useValueFormat(data.unit, currency)
  const { full, axis } = labelsFor(data.label_type, data.labels)
  const series: Series[] = data.series.map((s) => ({
    key: s.key,
    label: t(s.label),
    values: s.values,
  }))
  const firstColumn =
    data.label_type === 'day'
      ? t('charts.day')
      : data.label_type === 'month'
        ? t('charts.month')
        : t('charts.name')

  if (data.labels.length === 0) {
    return <p className='text-sm text-muted-foreground'>{t('charts.empty')}</p>
  }

  const chart =
    data.kind === 'line' ? (
      <LineChart
        labels={full}
        axisLabels={axis}
        series={series}
        unit={data.unit}
        currency={currency}
        format={format}
        short={short}
        label={title}
      />
    ) : data.label_type === 'text' ? (
      <RowBars
        labels={full}
        series={series}
        unit={data.unit}
        stacked={data.stacked}
        format={format}
        label={title}
      />
    ) : (
      <ColumnChart
        labels={full}
        axisLabels={axis}
        series={series}
        unit={data.unit}
        currency={currency}
        format={format}
        short={short}
        label={title}
      />
    )

  return (
    <div className='grid grid-cols-1 gap-2'>
      <Legend series={series} />
      <ChartOrTable
        chart={chart}
        table={
          <ChartTable
            caption={title}
            labels={full}
            series={series}
            format={format}
            firstColumn={firstColumn}
          />
        }
      />
    </div>
  )
}

function StatValue({ item, currency }: { item: StatItem; currency: string }) {
  const { t } = useTranslation()
  const { full } = useValueFormat(item.unit, currency)
  const text =
    item.of === undefined
      ? full(item.value)
      : t('dashboard.of', { value: full(item.value), of: full(item.of) })
  return (
    <span
      className={cn(
        'text-xl font-semibold [overflow-wrap:anywhere] tabular-nums sm:text-2xl',
        item.tone && TONES[item.tone]
      )}
    >
      {text}
    </span>
  )
}

export function WidgetCard({
  widget,
  currency,
}: {
  widget: Widget
  currency: string
}) {
  const { t } = useTranslation()
  const title = t(widget.title)

  if (widget.kind === 'list') {
    return (
      <Card aria-label={title} role='region' className='gap-3 py-4'>
        <CardHeader className='px-4'>
          <CardTitle className='text-base'>{title}</CardTitle>
        </CardHeader>
        <CardContent className='px-4'>
          <ul className='grid grid-cols-1 gap-2'>
            {widget.rows.map((row, i) => {
              const text = t(row.label, row.params)
              return (
                <li
                  key={`${row.label}-${i}`}
                  className='flex items-start gap-2 text-sm'
                >
                  <span
                    aria-hidden
                    className={cn(
                      'mt-1.5 inline-block size-2 shrink-0 rounded-full bg-current',
                      TONES[row.tone]
                    )}
                  />
                  {row.link ? (
                    <Link
                      to={row.link}
                      className='min-w-0 underline-offset-2 hover:underline'
                    >
                      {text}
                    </Link>
                  ) : (
                    <span className='min-w-0'>{text}</span>
                  )}
                </li>
              )
            })}
          </ul>
        </CardContent>
      </Card>
    )
  }

  if (widget.kind === 'stats') {
    return (
      <Card aria-label={title} role='region' className='gap-3 py-4'>
        <CardHeader className='px-4'>
          <CardTitle className='text-base'>{title}</CardTitle>
          {widget.closed && (
            <p className='text-sm text-muted-foreground'>
              {t('dashboard.closedToday')}
            </p>
          )}
        </CardHeader>
        <CardContent className='grid grid-cols-1 gap-4 px-4'>
          <dl className='grid grid-cols-2 gap-x-4 gap-y-3 md:grid-cols-4'>
            {widget.items.map((item) => (
              <div key={item.label} className='grid min-w-0 gap-0.5'>
                <dt className='truncate text-xs text-muted-foreground'>
                  {item.link ? (
                    <Link
                      to={item.link}
                      className='underline-offset-2 hover:underline'
                    >
                      {t(item.label)}
                    </Link>
                  ) : (
                    t(item.label)
                  )}
                </dt>
                <dd>
                  <StatValue item={item} currency={currency} />
                </dd>
              </div>
            ))}
          </dl>
          {widget.chart && (
            <ChartView data={widget.chart} title={title} currency={currency} />
          )}
        </CardContent>
      </Card>
    )
  }

  return (
    <Card aria-label={title} role='region' className='min-w-0 gap-3 py-4'>
      <CardHeader className='flex flex-row items-baseline justify-between gap-2 px-4'>
        <div className='grid min-w-0 gap-0.5'>
          <CardTitle className='text-base'>{title}</CardTitle>
          {widget.subtitle && (
            <p className='text-xs text-muted-foreground'>{widget.subtitle}</p>
          )}
        </div>
        {widget.link && (
          <Link
            to={widget.link}
            className='text-xs text-muted-foreground underline-offset-2 hover:underline'
          >
            {t('dashboard.open')}
          </Link>
        )}
      </CardHeader>
      <CardContent className='px-4'>
        <ChartView data={widget} title={title} currency={currency} />
      </CardContent>
    </Card>
  )
}
