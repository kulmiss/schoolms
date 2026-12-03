import { describe, expect, it } from 'vitest'
import {
  compareMoney,
  currencyDecimals,
  formatMoney,
  parseMoney,
  subtractMoney,
} from './money'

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

  it('compares amounts exactly, even past what a float can hold', () => {
    expect(compareMoney('45000.00', '45000.00')).toBe(0)
    expect(compareMoney('45000.01', '45000.00')).toBe(1)
    expect(compareMoney('0.00', '0.01')).toBe(-1)
    expect(compareMoney('-1.00', '0.00')).toBe(-1)
    expect(compareMoney('999999999999999.99', '999999999999999.98')).toBe(1)
    expect(compareMoney('1250', '125')).toBe(1)
  })

  it('subtracts amounts exactly, keeping the decimals', () => {
    expect(subtractMoney('45900.00', '46000.00')).toBe('-100.00')
    expect(subtractMoney('0.50', '0.00')).toBe('0.50')
    expect(subtractMoney('46000.00', '46000.00')).toBe('0.00')
    expect(subtractMoney('0.00', '0.01')).toBe('-0.01')
    expect(subtractMoney('-1.00', '-3.50')).toBe('2.50')
    expect(subtractMoney('1500', '2000')).toBe('-500')
    expect(subtractMoney('999999999999999.99', '0.01')).toBe(
      '999999999999999.98'
    )
  })
})
