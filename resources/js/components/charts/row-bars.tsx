import { seriesColor, type Series, type Unit } from './chart-utils'

/**
 * One row per name (class, section…): the name, the value(s) and a bar. Works on any screen width.
 * Stacked: the series add up in one bar (e.g. collected + owed = charged). Otherwise one thin bar per series.
 * Percent bars run to 100; others to the biggest row.
 */
export function RowBars({
  labels,
  series,
  unit,
  stacked = false,
  format,
  label,
}: {
  labels: string[]
  series: Series[]
  unit: Unit
  stacked?: boolean
  format: (v: number | null) => string
  label: string
}) {
  const rowTotal = (i: number) =>
    series.reduce((sum, s) => sum + Math.max(0, s.values[i] ?? 0), 0)
  const max =
    unit === 'percent'
      ? 100
      : Math.max(
          1,
          ...labels.map((_, i) =>
            stacked
              ? rowTotal(i)
              : Math.max(0, ...series.map((s) => s.values[i] ?? 0))
          )
        )
  const pct = (v: number) => `${Math.min(100, (Math.max(0, v) / max) * 100)}%`

  return (
    <ul aria-label={label} className='grid grid-cols-1 gap-3'>
      {labels.map((name, i) => (
        <li key={`${name}-${i}`} className='grid grid-cols-1 gap-1'>
          <div className='flex flex-wrap items-baseline justify-between gap-x-2 text-sm'>
            <span className='min-w-0 [overflow-wrap:anywhere]'>{name}</span>
            <span className='ms-auto text-xs text-muted-foreground tabular-nums'>
              {series.map((s) => format(s.values[i] ?? null)).join(' · ')}
            </span>
          </div>
          {stacked ? (
            <div
              className='flex h-2.5 w-full gap-0.5 overflow-hidden rounded-sm bg-muted'
              aria-hidden
            >
              {series.map((s, si) => (
                <span
                  key={s.key}
                  className='h-full first:rounded-s-sm last:rounded-e-sm'
                  style={{
                    width: pct(s.values[i] ?? 0),
                    background: seriesColor(si),
                  }}
                />
              ))}
            </div>
          ) : (
            series.map((s, si) => (
              <div
                key={s.key}
                className='h-2.5 w-full rounded-sm bg-muted'
                aria-hidden
              >
                <div
                  className='h-full rounded-sm'
                  style={{
                    width: pct(s.values[i] ?? 0),
                    background: seriesColor(si),
                  }}
                />
              </div>
            ))
          )}
        </li>
      ))}
    </ul>
  )
}
