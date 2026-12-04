import { describe, expect, it } from 'vitest'
import {
  centsToText,
  rateToText,
  textToCents,
  textToRate,
  usd,
} from './billing-api'

describe('billing money', () => {
  it('turns cents into text and back exactly', () => {
    expect(centsToText(2500)).toBe('25.00')
    expect(centsToText(26220)).toBe('262.20')
    expect(centsToText(5)).toBe('0.05')
    expect(centsToText(0)).toBe('0.00')
    expect(textToCents('25')).toBe(2500)
    expect(textToCents('25.5')).toBe(2550)
    expect(textToCents(' 0.07 ')).toBe(7)
    expect(textToCents('25.505')).toBeNull()
    expect(textToCents('-1')).toBeNull()
    expect(textToCents('abc')).toBeNull()
    expect(textToCents('')).toBeNull()
  })

  it('shows US dollars', () => {
    expect(usd(26220)).toBe('$262.20')
  })

  it('reads and writes tax rates in hundredths of a percent', () => {
    expect(rateToText(1500)).toBe('15')
    expect(rateToText(1250)).toBe('12.5')
    expect(rateToText(725)).toBe('7.25')
    expect(rateToText(0)).toBe('0')
    expect(textToRate('16')).toBe(1600)
    expect(textToRate('12.5')).toBe(1250)
    expect(textToRate('7.25')).toBe(725)
    expect(textToRate('7.255')).toBeNull()
    expect(textToRate('x')).toBeNull()
  })
})
