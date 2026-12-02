import type { MarkInput, MarkSheet, MarkValue } from './api'

type Band = MarkSheet['scale']['bands'][number]

/** What a cell shows for a saved mark. */
export function cellText(mark: MarkValue | null): string {
  if (mark === null) return ''
  if (mark.state === 'absent') return 'AB'
  if (mark.state === 'excused') return 'EX'
  return mark.word ?? (mark.score === null ? '' : String(mark.score))
}

/**
 * Reads what was typed in a cell: empty = not entered, A/AB = absent, E/EX = excused,
 * otherwise a number from 0 to the maximum with at most 2 decimals (null when wrong).
 */
export function readCell(
  text: string,
  max: number
): { state: MarkInput['state']; score: number | null } | null {
  const t = text.trim().toUpperCase()
  if (t === '') return { state: null, score: null }
  if (t === 'A' || t === 'AB') return { state: 'absent', score: null }
  if (t === 'E' || t === 'EX') return { state: 'excused', score: null }
  if (!/^\d+([.,]\d{1,2})?$/.test(t)) return null
  const score = Number(t.replace(',', '.'))
  return score <= max ? { state: 'scored', score } : null
}

/** The band for a % on a marks scale: the highest start at or below it. */
export function gradeFor(bands: Band[], percent: number): Band | undefined {
  return bands
    .filter((b) => b.min_percent !== null && b.min_percent <= percent + 1e-9)
    .sort((a, b) => (b.min_percent ?? 0) - (a.min_percent ?? 0))[0]
}

/**
 * Words-only sheets use a list: "word:<grade>", "state:absent", "state:excused" or ""
 * (prefixed, so a grade the school calls "AB" can never be read as "absent").
 */
export function wordValue(mark: MarkValue | null): string {
  if (mark === null) return ''
  if (mark.state !== 'scored') return `state:${mark.state}`
  return mark.word === null ? '' : `word:${mark.word}`
}

export function readWord(value: string): {
  state: MarkInput['state']
  score: null
  word: string | null
} {
  if (value === 'state:absent')
    return { state: 'absent', score: null, word: null }
  if (value === 'state:excused')
    return { state: 'excused', score: null, word: null }
  if (value.startsWith('word:'))
    return { state: 'scored', score: null, word: value.slice(5) }
  return { state: null, score: null, word: null }
}

export const round2 = (n: number) => Math.round(n * 100) / 100
