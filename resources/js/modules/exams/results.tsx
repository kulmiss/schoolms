import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { examsApi, type Setup } from './api'
import { resultsCsv } from './csv'

/** A section's results: the whole term, or one exam. */
export function ResultsTab({ setup }: { setup: Setup }) {
  const { t } = useTranslation()
  const year = setup.years.find((y) => y.is_current) ?? setup.years[0]
  const today = new Date().toISOString().slice(0, 10)
  const [term, setTerm] = useState(
    () =>
      year?.terms.find((tm) => tm.starts_on <= today && today <= tm.ends_on)
        ?.id ??
      year?.terms[0]?.id ??
      ''
  )
  const [exam, setExam] = useState('term')
  const [section, setSection] = useState(setup.sections[0]?.id ?? '')
  const exams = useQuery({
    queryKey: ['exams', 'list', term],
    queryFn: () => examsApi.list(term),
    enabled: term !== '',
  })
  const results = useQuery({
    queryKey: ['exams', 'results', section, term, exam],
    queryFn: () =>
      examsApi.results(section, exam === 'term' ? { term } : { exam }),
    enabled: section !== '' && term !== '',
  })

  if (setup.sections.length === 0)
    return <p className='text-muted-foreground'>{t('exams.results.none')}</p>

  const data = results.data

  return (
    <div className='grid gap-4'>
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='results-section'>{t('exams.results.section')}</Label>
          <Select value={section} onValueChange={setSection}>
            <SelectTrigger id='results-section' className='w-44'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {setup.sections.map((s) => (
                <SelectItem key={s.id} value={s.id}>
                  {s.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='results-term'>{t('exams.term')}</Label>
          <Select
            value={term}
            onValueChange={(v) => {
              setTerm(v)
              setExam('term')
            }}
          >
            <SelectTrigger id='results-term' className='w-36'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {year?.terms.map((tm) => (
                <SelectItem key={tm.id} value={tm.id}>
                  {tm.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='results-exam'>{t('exams.results.show')}</Label>
          <Select value={exam} onValueChange={setExam}>
            <SelectTrigger id='results-exam' className='w-48'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value='term'>
                {t('exams.results.termResult')}
              </SelectItem>
              {exams.data?.data.map((e) => (
                <SelectItem key={e.id} value={e.id}>
                  {e.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      </div>

      {data && data.rows.length > 0 && (
        <div className='flex flex-wrap gap-2 print:hidden'>
          <Button variant='outline' size='sm' onClick={() => window.print()}>
            {t('exams.results.print')}
          </Button>
          <Button
            variant='outline'
            size='sm'
            onClick={() => {
              const blob = new Blob(
                [
                  resultsCsv(data, {
                    student: t('exams.results.student'),
                    average: t('exams.results.average'),
                    grade: t('exams.results.grade'),
                    position: t('exams.results.position'),
                  }),
                ],
                { type: 'text/csv;charset=utf-8' }
              )
              const link = document.createElement('a')
              link.href = URL.createObjectURL(blob)
              link.download = `results-${data.section.label}.csv`
              link.click()
              URL.revokeObjectURL(link.href)
            }}
          >
            {t('exams.results.csv')}
          </Button>
        </div>
      )}
      {data && (
        <p className='text-sm text-muted-foreground'>
          {data.words
            ? t('exams.results.wordsHelp')
            : exam === 'term'
              ? t('exams.results.termHelp', {
                  exams: data.exams
                    .map((e) => `${e.name} ${e.weight}%`)
                    .join(' + '),
                })
              : t('exams.results.examHelp')}
        </p>
      )}
      {data && data.rows.length === 0 && (
        <p className='text-muted-foreground'>{t('exams.marks.noStudents')}</p>
      )}
      {data && data.rows.length > 0 && (
        <div className='results-sheet max-w-full overflow-x-auto rounded-md border'>
          <style>{`@media print { body * { visibility: hidden; } .results-sheet, .results-sheet * { visibility: visible; } .results-sheet { position: absolute; inset: 0; overflow: visible; } }`}</style>
          <table className='w-full border-collapse text-sm'>
            <caption className='sr-only'>
              {t('exams.results.caption', { section: data.section.label })}
            </caption>
            <thead>
              <tr className='border-b bg-muted/50'>
                <th
                  scope='col'
                  className='sticky left-0 bg-muted p-2 text-left font-medium'
                >
                  {t('exams.results.student')}
                </th>
                {data.subjects.map((s) => (
                  <th
                    key={s.id}
                    scope='col'
                    className='p-2 text-center font-medium'
                  >
                    <abbr title={s.name} className='no-underline'>
                      {s.code}
                    </abbr>
                  </th>
                ))}
                {!data.words && (
                  <>
                    <th scope='col' className='p-2 text-center font-medium'>
                      {t('exams.results.average')}
                    </th>
                    <th scope='col' className='p-2 text-center font-medium'>
                      {t('exams.results.grade')}
                    </th>
                    <th scope='col' className='p-2 text-center font-medium'>
                      {t('exams.results.position')}
                    </th>
                  </>
                )}
              </tr>
            </thead>
            <tbody>
              {data.rows.map((r) => (
                <tr key={r.student.id} className='border-b last:border-0'>
                  <th
                    scope='row'
                    className='sticky left-0 bg-background p-2 text-left font-normal whitespace-nowrap'
                  >
                    {r.student.name}
                  </th>
                  {data.subjects.map((s) => {
                    const cell = r.cells[s.id]
                    return (
                      <td
                        key={s.id}
                        className={cn(
                          'p-2 text-center whitespace-nowrap tabular-nums',
                          cell?.pass === false && 'text-destructive'
                        )}
                      >
                        {cell?.percent != null
                          ? `${cell.percent} ${cell.grade ?? ''}`
                          : (cell?.word ?? '–')}
                      </td>
                    )
                  })}
                  {!data.words && (
                    <>
                      <td className='p-2 text-center font-medium tabular-nums'>
                        {r.average ?? '–'}
                      </td>
                      <td
                        className={cn(
                          'p-2 text-center font-semibold',
                          r.pass === false && 'text-destructive'
                        )}
                      >
                        {r.grade ?? '–'}
                      </td>
                      <td className='p-2 text-center tabular-nums'>
                        {r.rank === null
                          ? '–'
                          : t('exams.results.rankOf', {
                              rank: r.rank,
                              of: data.ranked,
                            })}
                      </td>
                    </>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}
