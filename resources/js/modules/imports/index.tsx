import { Fragment, useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Download, FileUp, Printer } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, downloadFile, get, post, upload } from '@/lib/api'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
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

interface Column {
  key: string
  label: string
  required: boolean
  example: string
  help: string | null
}

interface ImportType {
  key: string
  label: string
  max_rows: number
  columns: Column[]
}

interface PreviewRow {
  line: number
  values: Record<string, string | null>
  errors: Record<string, string>
  duplicate: string | null
  notes: string[]
}

interface Preview {
  id: string
  type: string
  file_name: string
  ignored_columns: string[]
  columns: { key: string; label: string }[]
  rows: PreviewRow[]
  totals: { rows: number; ready: number; errors: number; duplicates: number }
  problem: string | null
}

interface Result {
  imported: number
  skipped_errors: number
  skipped_duplicates: number
  results: { line: number; label: string; code?: string | null }[]
}

/** Most bytes a file may have (the server checks this too). */
const MAX_BYTES = 5 * 1024 * 1024

export function ImportPage() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const types = useQuery({
    queryKey: ['imports', 'types'],
    queryFn: () => get<{ data: ImportType[] }>('/imports'),
  })
  const [type, setType] = useState('')
  const [file, setFile] = useState<File | null>(null)
  const [fileError, setFileError] = useState<string | null>(null)
  const [preview, setPreview] = useState<Preview | null>(null)
  const [withDuplicates, setWithDuplicates] = useState(false)
  const [result, setResult] = useState<Result | null>(null)
  const [busy, setBusy] = useState(false)

  const chosen = types.data?.data.find(
    (x) => x.key === (type || types.data?.data[0]?.key)
  )
  const failed = (e: unknown) =>
    toast.error(e instanceof ApiError ? e.message : t('app.error'))

  function reset() {
    setPreview(null)
    setResult(null)
    setFile(null)
    setFileError(null)
    setWithDuplicates(false)
  }

  async function check() {
    if (!chosen) return
    if (!file) return setFileError(t('imports.chooseFile'))
    if (file.size > MAX_BYTES) return setFileError(t('imports.tooBig'))
    const form = new FormData()
    form.append('file', file)
    setBusy(true)
    setFileError(null)
    try {
      setPreview(await upload<Preview>(`/imports/${chosen.key}`, form))
    } catch (e) {
      if (e instanceof ApiError && e.errors.file)
        setFileError(e.errors.file[0] ?? e.message)
      else failed(e)
    } finally {
      setBusy(false)
    }
  }

  async function run() {
    if (!preview) return
    setBusy(true)
    try {
      setResult(
        await post<Result>(`/import-batches/${preview.id}/run`, {
          include_duplicates: withDuplicates,
        })
      )
      setPreview(null)
      // New students, parents or invitations: refresh their lists.
      await client.invalidateQueries()
    } catch (e) {
      failed(e)
    } finally {
      setBusy(false)
    }
  }

  async function cancel() {
    if (preview)
      await del(`/import-batches/${preview.id}`).catch(() => undefined)
    reset()
  }

  const toImport = preview
    ? preview.totals.ready + (withDuplicates ? preview.totals.duplicates : 0)
    : 0

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('imports.title')}
          description={t('imports.description')}
        />

        {types.data && types.data.data.length === 0 && (
          <p className='text-muted-foreground'>{t('imports.nothing')}</p>
        )}

        {chosen && !preview && !result && (
          <div className='grid gap-4 lg:grid-cols-[1fr_1.2fr]'>
            <Card>
              <CardHeader>
                <CardTitle>{t('imports.step1')}</CardTitle>
              </CardHeader>
              <CardContent className='grid gap-4'>
                <div className='grid gap-2'>
                  <Label htmlFor='import-type'>{t('imports.what')}</Label>
                  <Select value={chosen.key} onValueChange={setType}>
                    <SelectTrigger id='import-type' className='w-full'>
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {types.data?.data.map((x) => (
                        <SelectItem key={x.key} value={x.key}>
                          {x.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
                <div className='flex flex-wrap gap-2'>
                  <Button
                    variant='outline'
                    onClick={() =>
                      downloadFile(
                        `/imports/${chosen.key}/template?format=xlsx`,
                        `${chosen.key}-template.xlsx`
                      ).catch(failed)
                    }
                  >
                    <Download /> {t('imports.templateExcel')}
                  </Button>
                  <Button
                    variant='outline'
                    onClick={() =>
                      downloadFile(
                        `/imports/${chosen.key}/template?format=csv`,
                        `${chosen.key}-template.csv`
                      ).catch(failed)
                    }
                  >
                    <Download /> {t('imports.templateCsv')}
                  </Button>
                </div>
                <div className='grid gap-2'>
                  <Label htmlFor='import-file'>{t('imports.step2')}</Label>
                  <Input
                    id='import-file'
                    type='file'
                    accept='.xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                    aria-invalid={Boolean(fileError)}
                    onChange={(e) => {
                      setFile(e.target.files?.[0] ?? null)
                      setFileError(null)
                    }}
                  />
                  <p className='text-xs text-muted-foreground'>
                    {t('imports.limits', { rows: chosen.max_rows })}
                  </p>
                  {fileError && (
                    <p className='text-sm text-destructive'>{fileError}</p>
                  )}
                </div>
                <Button
                  className='justify-self-start'
                  disabled={busy}
                  onClick={() => void check()}
                >
                  <FileUp /> {busy ? t('imports.checking') : t('imports.check')}
                </Button>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle>{t('imports.columns')}</CardTitle>
              </CardHeader>
              <CardContent>
                <ul className='divide-y text-sm'>
                  {chosen.columns.map((c) => (
                    <li key={c.key} className='grid gap-0.5 py-2'>
                      <p>
                        <code className='rounded bg-muted px-1'>{c.key}</code>{' '}
                        {c.required && (
                          <Badge variant='secondary'>
                            {t('imports.required')}
                          </Badge>
                        )}
                      </p>
                      <p className='text-muted-foreground'>
                        {c.help ?? c.label}
                        {c.example &&
                          ` · ${t('imports.example', { value: c.example })}`}
                      </p>
                    </li>
                  ))}
                </ul>
              </CardContent>
            </Card>
          </div>
        )}

        {preview && (
          <PreviewView
            preview={preview}
            withDuplicates={withDuplicates}
            setWithDuplicates={setWithDuplicates}
            toImport={toImport}
            busy={busy}
            onRun={() => void run()}
            onCancel={() => void cancel()}
          />
        )}

        {result && <ResultView result={result} onAgain={reset} />}
      </Main>
    </>
  )
}

function PreviewView({
  preview,
  withDuplicates,
  setWithDuplicates,
  toImport,
  busy,
  onRun,
  onCancel,
}: {
  preview: Preview
  withDuplicates: boolean
  setWithDuplicates: (v: boolean) => void
  toImport: number
  busy: boolean
  onRun: () => void
  onCancel: () => void
}) {
  const { t } = useTranslation()
  const [onlyProblems, setOnlyProblems] = useState(false)
  const labels = useMemo(
    () => Object.fromEntries(preview.columns.map((c) => [c.key, c.label])),
    [preview.columns]
  )
  // The first columns that have values are enough to recognise a row.
  const shown = preview.columns
    .map((c) => c.key)
    .filter((k) => preview.rows.some((r) => r.values[k] !== null))
    .slice(0, 4)
  const rows = onlyProblems
    ? preview.rows.filter(
        (r) => Object.keys(r.errors).length > 0 || r.duplicate !== null
      )
    : preview.rows

  return (
    <div className='flex flex-col gap-4'>
      <div className='flex flex-wrap items-center gap-2'>
        <h2 className='text-lg font-semibold'>{preview.file_name}</h2>
        <Badge variant='secondary'>
          {t('imports.ready', { count: preview.totals.ready })}
        </Badge>
        {preview.totals.errors > 0 && (
          <Badge variant='destructive'>
            {t('imports.withErrors', { count: preview.totals.errors })}
          </Badge>
        )}
        {preview.totals.duplicates > 0 && (
          <Badge variant='outline'>
            {t('imports.duplicates', { count: preview.totals.duplicates })}
          </Badge>
        )}
      </div>

      {preview.problem && (
        <Alert variant='destructive'>
          <AlertTitle>{t('imports.cannotRun')}</AlertTitle>
          <AlertDescription>{preview.problem}</AlertDescription>
        </Alert>
      )}
      {preview.ignored_columns.length > 0 && (
        <p className='text-sm text-muted-foreground'>
          {t('imports.ignored', { list: preview.ignored_columns.join(', ') })}
        </p>
      )}

      <label className='flex w-fit items-center gap-2 text-sm'>
        <Checkbox
          checked={onlyProblems}
          onCheckedChange={(v) => setOnlyProblems(v === true)}
        />
        {t('imports.onlyProblems')}
      </label>

      <div className='overflow-x-auto rounded-md border'>
        <table className='w-full text-sm'>
          <thead className='bg-muted/50 text-start'>
            <tr>
              <th className='p-2 text-start font-medium'>
                {t('imports.line')}
              </th>
              <th className='p-2 text-start font-medium'>
                {t('imports.status')}
              </th>
              {shown.map((k, i) => (
                <th
                  key={k}
                  className={`p-2 text-start font-medium ${i >= 2 ? 'hidden sm:table-cell' : ''}`}
                >
                  {labels[k]}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {rows.map((r) => {
              const errors = Object.entries(r.errors)
              const messages =
                errors.length > 0 || r.duplicate !== null || r.notes.length > 0
              return (
                <Fragment key={r.line}>
                  <tr className={messages ? '' : 'border-b'}>
                    <td className='p-2 text-muted-foreground'>{r.line}</td>
                    <td className='p-2'>
                      {errors.length > 0 ? (
                        <Badge variant='destructive'>
                          {t('imports.error')}
                        </Badge>
                      ) : r.duplicate ? (
                        <Badge variant='outline'>
                          {t('imports.duplicate')}
                        </Badge>
                      ) : (
                        <Badge variant='secondary'>{t('imports.ok')}</Badge>
                      )}
                    </td>
                    {shown.map((k, i) => (
                      <td
                        key={k}
                        className={`p-2 ${i >= 2 ? 'hidden sm:table-cell' : ''}`}
                      >
                        {r.values[k] ?? '—'}
                      </td>
                    ))}
                  </tr>
                  {messages && (
                    <tr className='border-b'>
                      <td />
                      <td colSpan={shown.length + 1} className='px-2 pb-2'>
                        <ul className='space-y-0.5 text-xs'>
                          {errors.map(([col, msg]) => (
                            <li key={col} className='text-destructive'>
                              {labels[col] ?? col}: {msg}
                            </li>
                          ))}
                          {r.duplicate && (
                            <li className='text-muted-foreground'>
                              {r.duplicate}
                            </li>
                          )}
                          {r.notes.map((n) => (
                            <li key={n} className='text-muted-foreground'>
                              {n}
                            </li>
                          ))}
                        </ul>
                      </td>
                    </tr>
                  )}
                </Fragment>
              )
            })}
          </tbody>
        </table>
      </div>

      <p className='text-sm text-muted-foreground'>
        {t('imports.allOrNothing')}
      </p>
      {preview.totals.duplicates > 0 && (
        <label className='flex w-fit items-center gap-2 text-sm'>
          <Checkbox
            checked={withDuplicates}
            onCheckedChange={(v) => setWithDuplicates(v === true)}
          />
          {t('imports.addDuplicates', { count: preview.totals.duplicates })}
        </label>
      )}
      <div className='flex flex-wrap gap-2'>
        <Button disabled={busy || toImport === 0} onClick={onRun}>
          {busy ? t('imports.running') : t('imports.run', { count: toImport })}
        </Button>
        <Button variant='outline' disabled={busy} onClick={onCancel}>
          {t('app.cancel')}
        </Button>
      </div>
    </div>
  )
}

function ResultView({
  result,
  onAgain,
}: {
  result: Result
  onAgain: () => void
}) {
  const { t } = useTranslation()
  const codes = result.results.filter((r) => r.code)

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('imports.done', { count: result.imported })}</CardTitle>
      </CardHeader>
      <CardContent className='grid gap-4'>
        {(result.skipped_errors > 0 || result.skipped_duplicates > 0) && (
          <p className='text-muted-foreground'>
            {t('imports.skipped', {
              errors: result.skipped_errors,
              duplicates: result.skipped_duplicates,
            })}
          </p>
        )}
        {codes.length > 0 && (
          <div className='grid gap-2'>
            <Alert>
              <AlertTitle>{t('imports.codesTitle')}</AlertTitle>
              <AlertDescription>{t('imports.codesText')}</AlertDescription>
            </Alert>
            <table className='w-full text-sm'>
              <tbody>
                {codes.map((c) => (
                  <tr key={c.line}>
                    <td className='p-2'>{c.label}</td>
                    <td className='p-2 font-mono'>{c.code}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            <Button
              variant='outline'
              className='justify-self-start print:hidden'
              onClick={() => window.print()}
            >
              <Printer /> {t('imports.print')}
            </Button>
          </div>
        )}
        <Button className='justify-self-start print:hidden' onClick={onAgain}>
          {t('imports.again')}
        </Button>
      </CardContent>
    </Card>
  )
}
