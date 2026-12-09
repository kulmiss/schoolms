import { describe, expect, it } from 'vitest'
import { monthBounds, monthGrid, monthOf, shiftMonth } from './month-grid'

describe('month grid', () => {
  it('covers whole weeks from the school week start (Gregorian)', () => {
    // December 2026 starts on a Tuesday and ends on a Thursday.
    const grid = monthGrid('gregorian', { year: 2026, month: 12 }, 1)
    expect(grid[0]).toEqual({
      iso: '2026-11-30',
      day: 30,
      inMonth: false,
      weekday: 1,
    })
    expect(grid.at(-1)).toEqual({
      iso: '2027-01-03',
      day: 3,
      inMonth: false,
      weekday: 0,
    })
    expect(grid.length % 7).toBe(0)
    expect(grid.filter((d) => d.inMonth)).toHaveLength(31)

    const sundayFirst = monthGrid('gregorian', { year: 2026, month: 12 }, 0)
    expect(sundayFirst[0]?.iso).toBe('2026-11-29')
  })

  it('handles February in leap and normal years', () => {
    expect(monthBounds('gregorian', { year: 2028, month: 2 })).toEqual({
      first: '2028-02-01',
      length: 29,
    })
    expect(monthBounds('gregorian', { year: 2027, month: 2 })).toEqual({
      first: '2027-02-01',
      length: 28,
    })
  })

  it('uses Ethiopian months: 30 days, then Pagume with 5 or 6', () => {
    expect(monthBounds('ethiopian', { year: 2019, month: 1 })).toEqual({
      first: '2026-09-11',
      length: 30,
    })
    expect(monthBounds('ethiopian', { year: 2018, month: 13 })).toEqual({
      first: '2026-09-06',
      length: 5,
    })
    // 2019 E.C. is a leap year: Pagume has 6 days.
    expect(monthBounds('ethiopian', { year: 2019, month: 13 })).toEqual({
      first: '2027-09-06',
      length: 6,
    })

    const grid = monthGrid('ethiopian', { year: 2019, month: 1 }, 1)
    const inside = grid.filter((d) => d.inMonth)
    expect(inside[0]).toMatchObject({ iso: '2026-09-11', day: 1 })
    expect(inside.at(-1)).toMatchObject({ iso: '2026-10-10', day: 30 })
  })

  it('moves between months and finds the month of a day', () => {
    expect(shiftMonth('ethiopian', { year: 2018, month: 13 }, 1)).toEqual({
      year: 2019,
      month: 1,
    })
    expect(shiftMonth('ethiopian', { year: 2019, month: 1 }, -1)).toEqual({
      year: 2018,
      month: 13,
    })
    expect(shiftMonth('gregorian', { year: 2026, month: 12 }, 1)).toEqual({
      year: 2027,
      month: 1,
    })
    expect(shiftMonth('gregorian', { year: 2027, month: 1 }, -1)).toEqual({
      year: 2026,
      month: 12,
    })
    expect(monthOf('ethiopian', '2026-09-10')).toEqual({
      year: 2018,
      month: 13,
    })
    expect(monthOf('gregorian', '2026-09-10')).toEqual({ year: 2026, month: 9 })
  })
})
