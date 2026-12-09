import { useState } from 'react'
import {
  niceScale,
  seriesColor,
  useWidth,
  type Series,
  type Unit,
} from './chart-utils'

const HEIGHT = 200
const PAD = { top: 12, right: 8, bottom: 24, left: 48 }

/** A bar with a 4 px round top, standing on the base line. */
function barPath(x: number, base: number, w: number, h: number): string {
  if (h <= 0) return ''
  const r = Math.min(4, w / 2, h)
  return `M${x},${base} V${base - h + r} Q${x},${base - h} ${x + r},${base - h} H${x + w - r} Q${x + w},${base - h} ${x + w},${base - h + r} V${base} Z`
}

/** Columns per period (e.g. months), side by side for each series, with a tooltip per period. */
export function ColumnChart({
  labels,
  axisLabels,
  series,
  unit,
  currency,
  format,
  short,
  label,
}: {
  labels: string[]
  axisLabels: string[]
  series: Series[]
  unit: Unit
  currency: string
  format: (v: number | null) => string
  short: (v: number) => string
  label: string
}) {
  const [ref, width] = useWidth<HTMLDivElement>()
  const [hover, setHover] = useState<number | null>(null)
  const n = Math.max(1, labels.length)
  const max = Math.max(
    0,
    ...series.flatMap((s) => s.values.filter((v): v is number => v !== null))
  )
  const { top, ticks } = niceScale(max, unit, currency)
  const plotW = Math.max(1, width - PAD.left - PAD.right)
  const plotH = HEIGHT - PAD.top - PAD.bottom
  const base = PAD.top + plotH
  const group = plotW / n
  const gap = 2
  const barW = Math.max(
    2,
    Math.min(28, (group * 0.7 - gap * (series.length - 1)) / series.length)
  )
  const groupW = barW * series.length + gap * (series.length - 1)
  const y = (v: number) => (v / top) * plotH
  const every = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(plotW / 48))))
  const center = (i: number) => PAD.left + group * i + group / 2
  const tipLeft =
    hover === null ? 0 : Math.min(Math.max(center(hover), 70), width - 70)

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
              y1={base - y(v)}
              y2={base - y(v)}
              className='stroke-border'
              strokeWidth={1}
            />
            <text
              x={PAD.left - 6}
              y={base - y(v) + 4}
              textAnchor='end'
              className='fill-muted-foreground text-[11px]'
            >
              {short(v)}
            </text>
          </g>
        ))}
        {labels.map((_, i) => (
          <g key={i}>
            {hover === i && (
              <rect
                x={PAD.left + group * i}
                y={PAD.top}
                width={group}
                height={plotH}
                className='fill-muted'
              />
            )}
            {series.map((s, si) => (
              <path
                key={s.key}
                d={barPath(
                  center(i) - groupW / 2 + si * (barW + gap),
                  base,
                  barW,
                  y(Math.max(0, s.values[i] ?? 0))
                )}
                fill={seriesColor(si)}
              />
            ))}
            {/* Every few months, and the last; a label too close to the last one is skipped. */}
            {(i === n - 1 || (i % every === 0 && n - 1 - i >= every)) && (
              <text
                x={center(i)}
                y={HEIGHT - 6}
                textAnchor='middle'
                className='fill-muted-foreground text-[11px]'
              >
                {axisLabels[i]}
              </text>
            )}
            <rect
              x={PAD.left + group * i}
              y={PAD.top}
              width={group}
              height={plotH}
              fill='transparent'
              data-testid='chart-point'
              onPointerEnter={() => setHover(i)}
              onPointerDown={() => setHover(i)}
            />
          </g>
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
