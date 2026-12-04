import { describe, expect, it } from 'vitest'
import { minorToText, niceScale } from './chart-utils'

describe('chart helpers', () => {
  it('turns cents into exact amounts for the currency', () => {
    expect(minorToText(2030050, 'KES')).toBe('20300.50')
    expect(minorToText(5, 'USD')).toBe('0.05')
    expect(minorToText(0, 'USD')).toBe('0.00')
    expect(minorToText(-150, 'USD')).toBe('-1.50')
    // No minor units in yen; three in Kuwaiti dinar.
    expect(minorToText(1234, 'JPY')).toBe('1234')
    expect(minorToText(1234, 'KWD')).toBe('1.234')
  })

  it('makes a round axis that always holds the biggest value', () => {
    expect(niceScale(66.7, 'percent')).toEqual({
      top: 100,
      ticks: [0, 25, 50, 75, 100],
    })
    expect(niceScale(0, 'count')).toEqual({ top: 1, ticks: [0, 1] })
    expect(niceScale(7, 'count')).toEqual({ top: 8, ticks: [0, 2, 4, 6, 8] })
    expect(niceScale(410, 'count')).toEqual({
      top: 500,
      ticks: [0, 100, 200, 300, 400, 500],
    })
    // Money ticks on whole currency units: 20,300.50 → 25,000.
    expect(niceScale(2030050, 'money', 'KES')).toEqual({
      top: 2500000,
      ticks: [0, 500000, 1000000, 1500000, 2000000, 2500000],
    })
    for (const max of [1, 3, 9, 11, 99, 101, 999, 12345, 987654]) {
      const { top, ticks } = niceScale(max, 'count')
      expect(top).toBeGreaterThanOrEqual(max)
      expect(ticks.length).toBeLessThanOrEqual(6)
      // Not more than twice the biggest value.
      expect(top).toBeLessThanOrEqual(Math.max(2, max * 2))
    }
  })
})
