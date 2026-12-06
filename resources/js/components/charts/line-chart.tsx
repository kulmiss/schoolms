import { useState } from 'react'
import {
  niceScale,
  seriesColor,
  useWidth,
  type Series,
  type Unit,
} from './chart-utils'

const HEIGHT = 200
const PAD = { top: 12, right: 12, bottom: 24, left: 48 }

/**
 * A line over time. Gaps (no data) break the line; each point has a dot; pointing at a day
 * shows a guide line and a tooltip with every series. Drawn at the real width, so text stays readable.
 */
export function LineChart({
  labels,
  axisLabels,
  series,
  unit,
  currency,
  format,
  short,
  label,
}: {
  /** Full labels (tooltips). */
  labels: string[]
  /** Short labels under the chart; only some are shown. */
  axisLabels: string[]
  series: Series[]
  unit: Unit
  currency: string
  format: (v: number | null) => string
  short: (v: number) => string
  /** What the chart shows, for screen readers. */
  label: string
}) {
  const [ref, width] = useWidth<HTMLDivElement>()
  const [hover, setHover] = useState<number | null>(null)
  const n = labels.length
  const max = Math.max(
    0,
    ...series.flatMap((s) => s.values.filter((v): v is number => v !== null))
  )
  const { top, ticks } = niceScale(max, unit, currency)
  const plotW = Math.max(1, width - PAD.left - PAD.right)
  const plotH = HEIGHT - PAD.top - PAD.bottom
  const x = (i: number) =>
    PAD.left + (n <= 1 ? plotW / 2 : (i * plotW) / (n - 1))
  const y = (v: number) => PAD.top + plotH - (v / top) * plotH
  // At most about one axis label per 70 px, always the first and the last.
  const every = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(plotW / 70))))
  const shownAxis = (i: number) =>
    i === 0 || i === n - 1 || (i % every === 0 && n - 1 - i >= every / 2)

  const segments = (values: (number | null)[]) => {
    const parts: string[] = []
    let open = false
    values.forEach((v, i) => {
      if (v === null) {
        open = false
        return
      }
      parts.push(`${open ? 'L' : 'M'}${x(i)},${y(v)}`)
      open = true
    })
    return parts.join(' ')
  }

  const tipLeft =
    hover === null ? 0 : Math.min(Math.max(x(hover), 70), width - 70)

  return (
    <div ref={ref} className='relative w-full min-w-0'>
      <svg
        width={width}
        height={HEIGHT}
        role='img'
        aria-label={label}
        className='block overflow-visible'
        onPointerLeave={() => setHover(null)}
      >
        {ticks.map((v) => (
          <g key={v}>
            <line
              x1={PAD.left}
              x2={width - PAD.right}
              y1={y(v)}
              y2={y(v)}
              className='stroke-border'
              strokeWidth={1}
            />
            <text
              x={PAD.left - 6}
              y={y(v) + 4}
              textAnchor='end'
              className='fill-muted-foreground text-[11px]'
            >
              {short(v)}
            </text>
          </g>
        ))}
        {axisLabels.map((text, i) =>
          shownAxis(i) ? (
            <text
              key={i}
              x={x(i)}
              y={HEIGHT - 6}
              textAnchor={i === 0 ? 'start' : i === n - 1 ? 'end' : 'middle'}
              className='fill-muted-foreground text-[11px]'
            >
              {text}
            </text>
          ) : null
        )}
        {hover !== null && (
          <line
            x1={x(hover)}
            x2={x(hover)}
            y1={PAD.top}
            y2={PAD.top + plotH}
            className='stroke-muted-foreground'
            strokeWidth={1}
            strokeDasharray='3 3'
          />
        )}
        {series.map((s, si) => (
          <g key={s.key} style={{ color: seriesColor(si) }}>
            <path
              d={segments(s.values)}
              fill='none'
              stroke='currentColor'
              strokeWidth={2}
              strokeLinejoin='round'
              strokeLinecap='round'
            />
            {s.values.map((v, i) =>
              v === null ? null : (
                <circle
                  key={i}
                  cx={x(i)}
                  cy={y(v)}
                  r={hover === i ? 5 : 4}
                  fill='currentColor'
                  className='stroke-background'
                  strokeWidth={2}
                />
              )
            )}
          </g>
        ))}
        {/* Wide hover bands, bigger than the dots: easy to point at or tap. */}
        {labels.map((_, i) => (
          <rect
            key={i}
            x={n <= 1 ? PAD.left : x(i) - plotW / (n - 1) / 2}
            y={PAD.top}
            width={n <= 1 ? plotW : plotW / (n - 1)}
            height={plotH}
            fill='transparent'
            data-testid='chart-point'
            onPointerEnter={() => setHover(i)}
            onPointerDown={() => setHover(i)}
          />
        ))}
      </svg>
      {hover !== null && (
        <div
          role='status'
          className='pointer-events-none absolute top-0 z-10 -translate-x-1/2 rounded-md border bg-popover px-2 py-1 text-xs shadow-sm'
          style={{ left: tipLeft }}
        >
          <div className='font-medium'>{labels[hover]}</div>
          {series.map((s, si) => (
            <div key={s.key} className='flex items-center gap-1.5 tabular-nums'>
              <span
                aria-hidden
                className='inline-block size-2 rounded-sm'
                style={{ background: seriesColor(si) }}
              />
              {series.length > 1 && (
                <span className='text-muted-foreground'>{s.label}:</span>
              )}
              {format(s.values[hover] ?? null)}
            </div>
          ))}
        </div>
      )}
    </div>
  )
}
