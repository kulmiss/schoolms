import { useState, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { seriesColor, type Series } from './chart-utils'

export function Legend({ series }: { series: Series[] }) {
  if (series.length < 2) return null
  return (
    <ul className='flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground'>
      {series.map((s, i) => (
        <li key={s.key} className='flex items-center gap-1.5'>
          <span
            aria-hidden
            className='inline-block size-2.5 rounded-sm'
            style={{ background: seriesColor(i) }}
          />
          {s.label}
        </li>
      ))}
    </ul>
  )
}

/** The same numbers as a table: for screen readers, and for anyone who prefers numbers. */
export function ChartTable({
  caption,
  labels,
  series,
  format,
  firstColumn,
}: {
  caption: string
  labels: string[]
  series: Series[]
  format: (v: number | null) => string
  firstColumn: string
}) {
  return (
    <div className='max-h-72 overflow-auto rounded-md border'>
      <table className='w-full text-sm'>
        <caption className='sr-only'>{caption}</caption>
        <thead className='sticky top-0 bg-muted'>
          <tr>
            <th scope='col' className='px-2 py-1 text-start font-medium'>
              {firstColumn}
            </th>
            {series.map((s) => (
              <th
                key={s.key}
                scope='col'
                className='px-2 py-1 text-end font-medium'
              >
                {s.label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {labels.map((label, i) => (
            <tr key={`${label}-${i}`} className='border-t'>
              <th scope='row' className='px-2 py-1 text-start font-normal'>
                {label}
              </th>
              {series.map((s) => (
                <td key={s.key} className='px-2 py-1 text-end tabular-nums'>
                  {format(s.values[i] ?? null)}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

/** A chart with a switch to see the same numbers as a table. */
export function ChartOrTable({
  chart,
  table,
}: {
  chart: ReactNode
  table: ReactNode
}) {
  const { t } = useTranslation()
  const [asTable, setAsTable] = useState(false)
  return (
    <div className='grid grid-cols-1 gap-2'>
      <div className={cn(asTable && 'hidden')}>{chart}</div>
      {asTable && table}
      <div>
        <Button
          type='button'
          variant='link'
          size='sm'
          className='h-auto px-0 text-xs'
          aria-pressed={asTable}
          onClick={() => setAsTable((v) => !v)}
        >
          {asTable ? t('charts.showChart') : t('charts.showTable')}
        </Button>
      </div>
    </div>
  )
}
