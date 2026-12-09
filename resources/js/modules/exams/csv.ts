import type { Results } from './api'

/** A spreadsheet cell: quoted, and never read as a formula by Excel. */
function csvCell(value: string | number | null): string {
  const text = value === null ? '' : String(value)
  const safe = /^[=+\-@\t\r]/.test(text) ? `'${text}` : text
  return `"${safe.replace(/"/g, '""')}"`
}

/** The results as a CSV file Excel opens (with a BOM, so names keep their letters). */
export function resultsCsv(
  data: Results,
  head: { student: string; average: string; grade: string; position: string }
): string {
  const header = [
    head.student,
    ...data.subjects.map((s) => s.code),
    ...(data.words ? [] : [head.average, head.grade, head.position]),
  ]
  const lines = data.rows.map((r) => [
    r.student.name,
    ...data.subjects.map((s) => {
      const c = r.cells[s.id]
      return c?.percent != null ? c.percent : (c?.word ?? null)
    }),
    ...(data.words ? [] : [r.average, r.grade, r.rank]),
  ])
  return (
    '\uFEFF' +
    [header, ...lines].map((l) => l.map(csvCell).join(',')).join('\r\n')
  )
}
