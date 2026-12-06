/**
 * Money on screen. The server sends and receives amounts as plain decimal text ("1250.50")
 * and keeps whole minor units; decimals per currency come from the browser's own CLDR data,
 * the same source as the server's config/currencies.php. No floats are used for maths.
 */

export function currencyDecimals(currency: string): number {
  return (
    new Intl.NumberFormat('en', {
      style: 'currency',
      currency,
    }).resolvedOptions().maximumFractionDigits ?? 2
  )
}

/** "1250.5" → "1250.50" (USD), or null when it is not a plain amount for this currency. */
export function parseMoney(text: string, currency: string): string | null {
  const decimals = currencyDecimals(currency)
  const pattern =
    decimals === 0
      ? /^(\d{1,15})$/
      : new RegExp(`^(\\d{1,15})(?:\\.(\\d{1,${decimals}}))?$`)
  const m = pattern.exec(text.trim())
  if (!m) return null
  const whole = m[1]!.replace(/^0+(?=\d)/, '')
  return decimals === 0
    ? whole
    : `${whole}.${(m[2] ?? '').padEnd(decimals, '0')}`
}

/** "1250.50" + USD → "$1,250.50" in the person's language (exact: the text is not turned into a float). */
export function formatMoney(
  amount: string,
  currency: string,
  locale?: string
): string {
  return new Intl.NumberFormat(locale, {
    style: 'currency',
    currency,
    currencyDisplay: 'narrowSymbol',
  }).format(amount as unknown as number)
}

/**
 * Compares two amounts the server sent (or parseMoney made) for the same currency, exactly:
 * −1, 0 or 1. Whole minor units as BigInt, so no float rounding.
 */
export function compareMoney(a: string, b: string): -1 | 0 | 1 {
  const minor = (text: string): bigint => {
    const negative = text.startsWith('-')
    const [whole = '0', fraction = ''] = text.replace(/^-/, '').split('.')
    const value = BigInt(`${whole}${fraction}` || '0')
    return negative ? -value : value
  }
  const x = minor(a)
  const y = minor(b)
  return x === y ? 0 : x > y ? 1 : -1
}

/**
 * a − b for two amounts the server sent (or parseMoney made) for the same currency, exactly:
 * whole minor units as BigInt, the result with the same decimals ("-100.00").
 */
export function subtractMoney(a: string, b: string): string {
  const decimals = a.split('.')[1]?.length ?? 0
  const minor = (text: string): bigint => {
    const negative = text.startsWith('-')
    const [whole = '0', fraction = ''] = text.replace(/^-/, '').split('.')
    const value = BigInt(`${whole}${fraction.padEnd(decimals, '0')}` || '0')
    return negative ? -value : value
  }
  const d = minor(a) - minor(b)
  const negative = d < 0n
  const digits = (negative ? -d : d).toString().padStart(decimals + 1, '0')
  const text =
    decimals === 0
      ? digits
      : `${digits.slice(0, -decimals)}.${digits.slice(-decimals)}`
  return negative ? `-${text}` : text
}
