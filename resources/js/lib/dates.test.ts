import { describe, expect, it } from 'vitest'
import { formatDate, formatDateTime, formatDay, zonedParts } from './dates'
import { type SchoolFormat } from './types'

const nairobi: SchoolFormat = {
  timezone: 'Africa/Nairobi',
  calendar: 'gregorian',
  date_format: 'DD/MM/YYYY',
  currency: 'KES',
  status: 'active',
  week_start: 1,
  weekend_days: [0, 6],
}

describe('school dates', () => {
  it('shows the time in the school time zone, not the browser one', () => {
    // 22:30 UTC on 31 Dec is already 1 Jan 01:30 in Nairobi (UTC+3).
    expect(zonedParts('2026-12-31T22:30:00Z', 'Africa/Nairobi')).toEqual({
      year: 2027,
      month: 1,
      day: 1,
      hour: 1,
      minute: 30,
    })
    expect(formatDateTime('2026-12-31T22:30:00Z', nairobi)).toBe(
      '01/01/2027 01:30'
    )
    expect(
      formatDateTime('2026-12-31T22:30:00Z', { ...nairobi, timezone: 'UTC' })
    ).toBe('31/12/2026 22:30')
  })

  it('uses every date format', () => {
    const day = { year: 2026, month: 3, day: 7 }
    expect(formatDay(day, 'DD/MM/YYYY', 'gregorian')).toBe('07/03/2026')
    expect(formatDay(day, 'MM/DD/YYYY', 'gregorian')).toBe('03/07/2026')
    expect(formatDay(day, 'YYYY-MM-DD', 'gregorian')).toBe('2026-03-07')
    expect(formatDay(day, 'DD.MM.YYYY', 'gregorian')).toBe('07.03.2026')
  })

  it('shows Ethiopian calendar days for Ethiopian schools', () => {
    const addis: SchoolFormat = {
      timezone: 'Africa/Addis_Ababa',
      calendar: 'ethiopian',
      date_format: 'DD/MM/YYYY',
      currency: 'ETB',
      status: 'active',
      week_start: 1,
      weekend_days: [0, 6],
    }
    // 11 Sep 2026 = 1 Meskerem 2019 E.C. (new year).
    expect(formatDate('2026-09-11T09:00:00Z', addis)).toBe('01/01/2019')
    // Pagume (month 13) exists: 6 Sep 2026 = 1 Pagume 2018.
    expect(formatDate('2026-09-06T09:00:00Z', addis)).toBe('01/13/2018')
    // Midnight crossing uses the school's time zone before converting.
    expect(formatDate('2026-09-10T21:30:00Z', addis)).toBe('01/01/2019')
  })
})
