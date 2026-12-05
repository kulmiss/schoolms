import { useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Download } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, downloadFile, get } from '@/lib/api'
import { zonedParts } from '@/lib/dates'
import { useSchoolFormat } from '@/lib/session'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { SchoolDateField } from '@/components/school-date-field'

type ReportInfo = {
  key: string
  title: string
  description: string
  filters: ('range' | 'section')[]
}
type ReportResult = {
  title: string
  subtitle: string | null
  columns: {
    label: string
    type: 'text' | 'number' | 'money' | 'percent' | 'date'
  }[]
  rows: string[][]
  totals: string[] | null
}

const ALL = 'all'
const pad = (n: number) => String(n).padStart(2, '0')
const isNumber = (type: string) =>
  type === 'number' || type === 'money' || type === 'percent'

/** Ready-made reports: choose, see on screen, download as CSV, Excel or PDF. */
export function ReportsPage() {
  const { t } = useTranslation()
  const { timezone } = useSchoolFormat()
  const today = useMemo(() => {
    const p = zonedParts(new Date().toISOString(), timezone)
    return `${p.year}-${pad(p.month)}-${pad(p.day)}`
  }, [timezone])
  const monthStart = `${today.slice(0, 8)}01`
  const list = useQuery({
    queryKey: ['reports', 'list'],
    queryFn: () =>
      get<{ data: ReportInfo[]; sections: { id: string; name: string }[] }>(
        '/reports'
      ),
  })
  const [key, setKey] = useState('')
  const [from, setFrom] = useState(monthStart)
  const [to, setTo] = useState(today)
  const [section, setSection] = useState(ALL)
  const [asked, setAsked] = useState<string | null>(null)
  const report = list.data?.data.find((r) => r.key === key)

  const query = (() => {
    if (!report) return ''
    const q = new URLSearchParams()
    if (report.filters.includes('range')) {
      q.set('from', from)
      q.set('to', to)
    }
    if (report.filters.includes('section') && section !== ALL)
      q.set('section', section)
    return q.toString()
  })()

  const result = useQuery({
    queryKey: ['reports', 'show', asked],
    queryFn: () => get<ReportResult>(asked!),
    enabled: asked !== null,
    retry: false,
  })
  const path = report
    ? `/reports/${report.key}${query ? `?${query}` : ''}`
    : null
  const ready =
    report !== undefined &&
    (!report.filters.includes('range') || (from !== '' && to !== ''))

  const download = async (format: 'csv' | 'xlsx' | 'pdf') => {
    if (!report) return
    const q = new URLSearchParams(query)
    q.set('format', format)
    try {
      await downloadFile(
        `/reports/${report.key}/download?${q.toString()}`,
        `${report.key}.${format}`
      )
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('reports.failed'))
    }
  }

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('reports.title')}
          description={t('reports.description')}
        />
        {list.isPending ? (
          <p className='text-sm text-muted-foreground'>{t('app.loading')}</p>
        ) : list.isError ? (
          <p role='alert' className='text-sm text-destructive'>
            {t('app.error')}
          </p>
        ) : list.data.data.length === 0 ? (
          <p className='text-muted-foreground'>{t('reports.none')}</p>
        ) : (
          <Card>
            <CardContent className='grid grid-cols-1 gap-4'>
              <div className='grid min-w-0 gap-1.5'>
                <Label htmlFor='report-key'>{t('reports.choose')}</Label>
                <Select
                  value={key}
                  onValueChange={(v) => {
                    setKey(v)
                    setAsked(null)
                  }}
                >
                  <SelectTrigger id='report-key' className='w-full sm:w-96'>
                    <SelectValue placeholder={t('reports.choose')} />
                  </SelectTrigger>
                  <SelectContent>
                    {list.data.data.map((r) => (
                      <SelectItem key={r.key} value={r.key}>
                        {r.title}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                {report && (
                  <p className='text-sm text-muted-foreground'>
                    {report.description}
                  </p>
                )}
              </div>
              {report?.filters.includes('range') && (
                <div className='grid grid-cols-1 gap-4 sm:grid-cols-2'>
                  <div className='grid min-w-0 gap-1.5'>
                    <Label htmlFor='report-from'>{t('reports.from')}</Label>
                    <SchoolDateField
                      id='report-from'
                      value={from}
                      onChange={setFrom}
                    />
                  </div>
                  <div className='grid min-w-0 gap-1.5'>
                    <Label htmlFor='report-to'>{t('reports.to')}</Label>
                    <SchoolDateField
                      id='report-to'
                      value={to}
                      onChange={setTo}
                    />
                  </div>
                </div>
              )}
              {report?.filters.includes('section') && (
                <div className='grid min-w-0 gap-1.5'>
                  <Label htmlFor='report-section'>{t('reports.class')}</Label>
                  <Select value={section} onValueChange={setSection}>
                    <SelectTrigger
                      id='report-section'
                      className='w-full sm:w-72'
                    >
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value={ALL}>
                        {t('reports.allClasses')}
                      </SelectItem>
                      {list.data.sections.map((s) => (
                        <SelectItem key={s.id} value={s.id}>
                          {s.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
              )}
              {report && (
                <div className='flex flex-wrap gap-2'>
                  <Button
                    type='button'
                    disabled={!ready}
                    onClick={() => setAsked(path)}
                  >
                    {t('reports.show')}
                  </Button>
                  {(['csv', 'xlsx', 'pdf'] as const).map((f) => (
                    <Button
                      key={f}
                      type='button'
                      variant='outline'
                      disabled={!ready}
                      onClick={() => download(f)}
                    >
                      <Download aria-hidden className='size-4' />
                      {t(`reports.${f}`)}
                    </Button>
                  ))}
                </div>
              )}
            </CardContent>
          </Card>
        )}
        {asked !== null && (
          <ResultView
            result={result.data}
            pending={result.isPending}
            error={result.error}
          />
        )}
      </Main>
    </>
  )
}

function ResultView({
  result,
  pending,
  error,
}: {
  result?: ReportResult
  pending: boolean
  error: unknown
}) {
  const { t } = useTranslation()
  if (pending)
    return <p className='text-sm text-muted-foreground'>{t('app.loading')}</p>
  if (error || !result) {
    return (
      <p role='alert' className='text-sm text-destructive'>
        {error instanceof ApiError ? error.message : t('reports.failed')}
      </p>
    )
  }
  return (
    <Card aria-label={result.title} role='region' className='min-w-0'>
      <CardHeader>
        <CardTitle className='text-base'>{result.title}</CardTitle>
        {result.subtitle && (
          <CardDescription>{result.subtitle}</CardDescription>
        )}
      </CardHeader>
      <CardContent>
        {result.rows.length === 0 ? (
          <p className='text-sm text-muted-foreground'>{t('reports.empty')}</p>
        ) : (
          <div className='max-h-[70vh] overflow-auto rounded-md border'>
            <table className='w-full text-sm'>
              <caption className='sr-only'>{result.title}</caption>
              <thead className='sticky top-0 bg-muted'>
                <tr>
                  {result.columns.map((c) => (
                    <th
                      key={c.label}
                      scope='col'
                      className={cn(
                        'px-2 py-1.5 font-medium whitespace-nowrap',
                        isNumber(c.type) ? 'text-end' : 'text-start'
                      )}
                    >
                      {c.label}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {result.rows.map((row, i) => (
                  <tr key={i} className='border-t'>
                    {row.map((cell, j) => (
                      <td
                        key={j}
                        className={cn(
                          'px-2 py-1.5',
                          isNumber(result.columns[j]!.type)
                            ? 'text-end whitespace-nowrap tabular-nums'
                            : 'text-start whitespace-nowrap'
                        )}
                      >
                        {cell}
                      </td>
                    ))}
                  </tr>
                ))}
                {result.totals && (
                  <tr className='border-t-2 font-semibold'>
                    {result.totals.map((cell, j) => (
                      <td
                        key={j}
                        className={cn(
                          'px-2 py-1.5',
                          isNumber(result.columns[j]!.type)
                            ? 'text-end whitespace-nowrap tabular-nums'
                            : 'text-start whitespace-nowrap'
                        )}
                      >
                        {cell}
                      </td>
                    ))}
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        )}
      </CardContent>
    </Card>
  )
}
