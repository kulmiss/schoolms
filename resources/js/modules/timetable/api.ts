export interface PeriodRow {
  id: string
  name: string
  starts_at: string
  ends_at: string
  is_break: boolean
}

export interface Schedule {
  id: string
  name: string
  weekdays: number[]
  periods: PeriodRow[]
}

export interface Lesson {
  id: string
  weekday: number
  period: { id: string; name: string; starts_at: string; ends_at: string }
  section: { id: string; name: string }
  subject: { id: string; name: string; code: string | null }
  teacher: { id: string; name: string | null } | null
  warnings?: string[]
}

export interface Week {
  year: { id: string; name: string }
  days: { weekday: number; schedule: string }[]
  schedules: { id: string; name: string; periods: PeriodRow[] }[]
  entries: Lesson[]
}

export interface SectionWeek extends Week {
  section: { id: string; name: string }
  subjects: {
    id: string
    name: string
    is_elective: boolean
    per_week: number | null
    planned: number
  }[]
  teachers: Person[]
}

export interface Person {
  id: string
  name: string
  assigned: boolean
}

/** Day names in the person's language (0 = Sunday … 6 = Saturday). */
export function dayName(
  weekday: number,
  locale: string,
  width: 'long' | 'short' = 'long'
): string {
  // 4 January 1970 was a Sunday.
  return new Intl.DateTimeFormat(locale, {
    weekday: width,
    timeZone: 'UTC',
  }).format(new Date(Date.UTC(1970, 0, 4 + weekday)))
}
