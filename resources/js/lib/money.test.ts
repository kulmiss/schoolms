import { describe, expect, it } from 'vitest'
import { currencyDecimals, formatMoney, parseMoney } from './money'

describe('money', () => {
  it('knows the decimals of each currency', () => {
    expect(currencyDecimals('USD')).toBe(2)
    expect(currencyDecimals('UGX')).toBe(0)
    expect(currencyDecimals('KWD')).toBe(3)
    expect(currencyDecimals('ETB')).toBe(2)
  })

  it('reads plain amounts exactly, like the server', () => {
    expect(parseMoney('1250.5', 'USD')).toBe('1250.50')
    expect(parseMoney(' 007 ', 'USD')).toBe('7.00')
    expect(parseMoney('0', 'USD')).toBe('0.00')
    expect(parseMoney('1.005', 'USD')).toBeNull()
    expect(parseMoney('1250', 'UGX')).toBe('1250')
    expect(parseMoney('1250.5', 'UGX')).toBeNull()
    expect(parseMoney('1.005', 'KWD')).toBe('1.005')
    expect(parseMoney('-5', 'USD')).toBeNull()
    expect(parseMoney('1,250', 'USD')).toBeNull()
    expect(parseMoney('', 'USD')).toBeNull()
  })

  it('shows amounts with the currency, without float rounding', () => {
    expect(formatMoney('1250.50', 'USD', 'en')).toBe('$1,250.50')
    expect(formatMoney('9999999999.99', 'USD', 'en')).toBe('$9,999,999,999.99')
    // The symbol differs between browsers; the number must not get decimals.
    expect(formatMoney('1250', 'UGX', 'en')).toMatch(/^\D*1,250$/)
  })
})
