/** Splits a school year into n terms of about equal length (n = 0: no terms). Days are "YYYY-MM-DD". */
export function splitTerms(
  startsOn: string,
  endsOn: string,
  n: number
): { n: number; starts_on: string; ends_on: string }[] {
  if (n <= 0 || !startsOn || !endsOn || endsOn <= startsOn) return []
  const day = 86_400_000
  const start = Date.parse(`${startsOn}T00:00:00Z`)
  const end = Date.parse(`${endsOn}T00:00:00Z`)
  const total = Math.round((end - start) / day) + 1
  const iso = (ms: number) => new Date(ms).toISOString().slice(0, 10)
  const out = []
  for (let i = 0; i < n; i++) {
    const from = start + Math.round((total * i) / n) * day
    const to =
      i === n - 1 ? end : start + (Math.round((total * (i + 1)) / n) - 1) * day
    out.push({ n: i + 1, starts_on: iso(from), ends_on: iso(to) })
  }
  return out
}
