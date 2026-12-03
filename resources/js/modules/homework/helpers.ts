import { zonedParts } from '@/lib/dates'
import { type SectionOption } from './api'

/** The day after today in the school's time zone (YYYY-MM-DD). */
export function schoolTomorrow(timezone: string, now = new Date()): string {
  const p = zonedParts(now.toISOString(), timezone)
  return new Date(Date.UTC(p.year, p.month - 1, p.day + 1))
    .toISOString()
    .slice(0, 10)
}

/** Subjects every chosen section has (by id), in the first section's order. */
export function commonSubjects(
  options: SectionOption[],
  chosen: string[]
): { id: string; name: string }[] {
  const picked = options.filter((o) => chosen.includes(o.id))
  const [first, ...rest] = picked
  if (!first) return []
  return first.subjects.filter((s) =>
    rest.every((o) => o.subjects.some((x) => x.id === s.id))
  )
}
