import { describe, expect, it } from 'vitest'
import { splitTerms } from './terms'

describe('splitTerms', () => {
  it('splits a year into terms that touch and cover every day', () => {
    const terms = splitTerms('2026-09-01', '2027-07-31', 3)
    expect(terms.map((t) => [t.starts_on, t.ends_on])).toEqual([
      ['2026-09-01', '2026-12-20'],
      ['2026-12-21', '2027-04-11'],
      ['2027-04-12', '2027-07-31'],
    ])
  })

  it('handles leap days and two terms', () => {
    expect(splitTerms('2027-09-01', '2028-08-31', 2)).toEqual([
      { n: 1, starts_on: '2027-09-01', ends_on: '2028-03-01' },
      { n: 2, starts_on: '2028-03-02', ends_on: '2028-08-31' },
    ])
  })

  it('never leaves a gap or overlap, for any number of terms', () => {
    const next = (d: string) =>
      new Date(Date.parse(`${d}T00:00:00Z`) + 86_400_000)
        .toISOString()
        .slice(0, 10)
    for (const n of [1, 2, 3, 4, 7]) {
      const terms = splitTerms('2026-01-05', '2026-12-18', n)
      expect(terms).toHaveLength(n)
      expect(terms[0]?.starts_on).toBe('2026-01-05')
      expect(terms[n - 1]?.ends_on).toBe('2026-12-18')
      for (let i = 1; i < n; i++)
        expect(terms[i]?.starts_on).toBe(next(terms[i - 1]?.ends_on ?? ''))
    }
  })

  it('makes no terms when asked for none or when the dates are wrong', () => {
    expect(splitTerms('2026-09-01', '2027-07-31', 0)).toEqual([])
    expect(splitTerms('2027-07-31', '2026-09-01', 2)).toEqual([])
    expect(splitTerms('', '2026-09-01', 2)).toEqual([])
  })
})
