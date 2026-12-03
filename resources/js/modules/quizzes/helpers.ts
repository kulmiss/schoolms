import { type TFunction } from 'i18next'
import { type Option, type Question } from './api'

/** Every subject the person may use, once, by name. */
export function subjectsOf(options: Option[]): { id: string; name: string }[] {
  const seen = new Map<string, string>()
  options.forEach((o) => o.subjects.forEach((s) => seen.set(s.id, s.name)))
  return [...seen]
    .map(([id, name]) => ({ id, name }))
    .sort((a, b) => a.name.localeCompare(b.name))
}

/** The right answer in words, for the bank list. */
export function answerText(
  q: Pick<Question, 'kind' | 'choices' | 'answer'>,
  t: TFunction
): string {
  if (q.kind === 'choice') return q.choices?.[Number(q.answer)] ?? ''
  if (q.kind === 'truefalse')
    return q.answer === true ? t('quizzes.true') : t('quizzes.false')
  if (q.kind === 'short') return (q.answer as string[]).join(' / ')
  const n = q.answer as { value: number; range: number }
  return n.range > 0
    ? t('quizzes.bank.range', { value: n.value, range: n.range })
    : String(n.value)
}

/** "YYYY-MM-DD HH:mm" in the school's time zone, from an instant. */
export function localStamp(
  timeZone: string,
  at: Date
): { day: string; time: string } {
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat('en-GB', {
      timeZone,
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      hourCycle: 'h23',
    })
      .formatToParts(at)
      .map((p) => [p.type, p.value])
  )
  return {
    day: `${parts.year}-${parts.month}-${parts.day}`,
    time: `${parts.hour}:${parts.minute}`,
  }
}

/** The next day of a "YYYY-MM-DD" day. */
export function nextDay(day: string): string {
  const [y, m, d] = day.split('-').map(Number) as [number, number, number]
  return new Date(Date.UTC(y, m - 1, d + 1)).toISOString().slice(0, 10)
}

/** "1:05" or "12:00:09" for a number of seconds (never below 0). */
export function clock(seconds: number): string {
  const s = Math.max(0, Math.floor(seconds))
  const h = Math.floor(s / 3600)
  const m = Math.floor((s % 3600) / 60)
  const pad = (n: number) => String(n).padStart(2, '0')
  return h > 0 ? `${h}:${pad(m)}:${pad(s % 60)}` : `${m}:${pad(s % 60)}`
}
