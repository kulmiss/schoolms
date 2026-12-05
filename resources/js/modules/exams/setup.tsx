import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Check, Pencil, Trash2, X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useCan } from '@/lib/session'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import {
  type ExamType,
  examsApi,
  fieldErrors,
  type PassRules,
  type Setup,
} from './api'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

export function ExamSetup({ setup }: { setup: Setup }) {
  return (
    <div className='grid gap-4'>
      <ExamTypes types={setup.types} />
      <TermWeights setup={setup} />
      <PassRulesCard rules={setup.settings} />
    </div>
  )
}

function ExamTypes({ types }: { types: ExamType[] }) {
  const { t } = useTranslation()
  const manage = useCan()('exams.manage')
  const client = useQueryClient()
  const [name, setName] = useState('')
  const [code, setCode] = useState('')
  const [editing, setEditing] = useState<ExamType | null>(null)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const refresh = () => client.invalidateQueries({ queryKey: ['exams'] })

  async function run(work: () => Promise<unknown>): Promise<boolean> {
    setErrors({})
    try {
      await work()
      await refresh()
      return true
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0)
        setErrors(fieldErrors(err.errors))
      else failed(err, t('app.error'))
      return false
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <h2>{t('exams.types.title')}</h2>
        </CardTitle>
      </CardHeader>
      <CardContent className='grid gap-3'>
        <p className='text-sm text-muted-foreground'>{t('exams.types.help')}</p>
        {types.length === 0 && (
          <p className='text-muted-foreground'>{t('exams.types.empty')}</p>
        )}
        <ul className='grid gap-2'>
          {types.map((type) =>
            editing?.id === type.id ? (
              <li key={type.id} className='flex flex-wrap items-end gap-2'>
                <Input
                  aria-label={t('exams.types.name')}
                  className='w-48'
                  value={editing.name}
                  maxLength={60}
                  onChange={(e) =>
                    setEditing({ ...editing, name: e.target.value })
                  }
                />
                <Input
                  aria-label={t('exams.types.code')}
                  className='w-24'
                  value={editing.code}
                  maxLength={10}
                  onChange={(e) =>
                    setEditing({ ...editing, code: e.target.value })
                  }
                />
                <Button
                  size='icon'
                  aria-label={t('app.save')}
                  onClick={() =>
                    void run(() =>
                      examsApi.updateType(editing.id, {
                        name: editing.name,
                        code: editing.code,
                      })
                    ).then((ok) => ok && setEditing(null))
                  }
                >
                  <Check />
                </Button>
                <Button
                  size='icon'
                  variant='ghost'
                  aria-label={t('app.cancel')}
                  onClick={() => setEditing(null)}
                >
                  <X />
                </Button>
              </li>
            ) : (
              <li
                key={type.id}
                className='flex items-center justify-between gap-2 rounded-md border px-3 py-2'
              >
                <span>
                  {type.name}{' '}
                  <span className='text-sm text-muted-foreground'>
                    {type.code}
                  </span>
                </span>
                {manage && (
                  <span className='flex gap-1'>
                    <Button
                      variant='ghost'
                      size='icon'
                      aria-label={t('exams.types.edit', { name: type.name })}
                      onClick={() => setEditing(type)}
                    >
                      <Pencil />
                    </Button>
                    <Button
                      variant='ghost'
                      size='icon'
                      aria-label={t('exams.types.delete', { name: type.name })}
                      onClick={() =>
                        void run(() => examsApi.removeType(type.id))
                      }
                    >
                      <Trash2 />
                    </Button>
                  </span>
                )}
              </li>
            )
          )}
        </ul>
        {manage && (
          <form
            className='flex flex-wrap items-end gap-2'
            onSubmit={(e) => {
              e.preventDefault()
              void run(() => examsApi.addType({ name, code })).then((ok) => {
                if (ok) {
                  setName('')
                  setCode('')
                }
              })
            }}
          >
            <div className='grid gap-1'>
              <Label htmlFor='type-name'>{t('exams.types.name')}</Label>
              <Input
                id='type-name'
                className='w-48'
                value={name}
                maxLength={60}
                placeholder={t('exams.types.namePlaceholder')}
                onChange={(e) => setName(e.target.value)}
              />
            </div>
            <div className='grid gap-1'>
              <Label htmlFor='type-code'>{t('exams.types.code')}</Label>
              <Input
                id='type-code'
                className='w-24'
                value={code}
                maxLength={10}
                placeholder='CAT'
                onChange={(e) => setCode(e.target.value)}
              />
            </div>
            <Button
              type='submit'
              disabled={name.trim() === '' || code.trim() === ''}
            >
              {t('exams.types.add')}
            </Button>
          </form>
        )}
        {Object.values(errors).map((m) => (
          <p key={m} className='text-sm text-destructive' role='alert'>
            {m}
          </p>
        ))}
      </CardContent>
    </Card>
  )
}

function TermWeights({ setup }: { setup: Setup }) {
  const { t } = useTranslation()
  const manage = useCan()('exams.manage')
  const client = useQueryClient()
  const first =
    setup.years.find((y) => y.is_current)?.id ?? setup.years[0]?.id ?? ''
  const [yearId, setYearId] = useState(first)
  const year = setup.years.find((y) => y.id === yearId)
  const [values, setValues] = useState<Record<string, string>>({})
  const [error, setError] = useState('')
  const value = (term: { id: string; weight: number }) =>
    values[term.id] ?? String(term.weight)
  const total = (year?.terms ?? []).reduce(
    (sum, term) => sum + Math.round(Number(value(term)) * 100),
    0
  )
  const editable = manage && year !== undefined && !year.archived

  async function save(weights: { term: string; weight: number }[] | null) {
    if (!year) return
    setError('')
    try {
      await examsApi.termWeights(year.id, weights)
      await client.invalidateQueries({ queryKey: ['exams', 'setup'] })
      setValues({})
      toast.success(t('exams.saved'))
    } catch (err) {
      if (err instanceof ApiError) setError(err.message)
      else failed(err, t('app.error'))
    }
  }

  if (setup.years.length === 0) return null

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <h2>{t('exams.termWeights.title')}</h2>
        </CardTitle>
      </CardHeader>
      <CardContent className='grid gap-3'>
        <p className='text-sm text-muted-foreground'>
          {t('exams.termWeights.help')}
        </p>
        <div className='grid w-40 gap-1'>
          <Label htmlFor='weights-year'>{t('exams.year')}</Label>
          <Select
            value={yearId}
            onValueChange={(v) => {
              setYearId(v)
              setValues({})
            }}
          >
            <SelectTrigger id='weights-year'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {setup.years.map((y) => (
                <SelectItem key={y.id} value={y.id}>
                  {y.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        {year?.terms.length === 0 && (
          <p className='text-muted-foreground'>{t('exams.noTerms')}</p>
        )}
        <div className='flex flex-wrap gap-3'>
          {year?.terms.map((term) => (
            <div key={term.id} className='grid w-28 gap-1'>
              <Label htmlFor={`weight-${term.id}`}>{term.name} (%)</Label>
              <Input
                id={`weight-${term.id}`}
                type='number'
                inputMode='decimal'
                min={0}
                max={100}
                step={0.01}
                disabled={!editable}
                value={value(term)}
                onChange={(e) =>
                  setValues((v) => ({ ...v, [term.id]: e.target.value }))
                }
              />
            </div>
          ))}
        </div>
        {year && year.terms.length > 0 && (
          <p
            className={total === 10000 ? 'text-sm' : 'text-sm text-destructive'}
          >
            {t('exams.termWeights.total', { total: total / 100 })}
          </p>
        )}
        {error && (
          <p className='text-sm text-destructive' role='alert'>
            {error}
          </p>
        )}
        {editable && year.terms.length > 0 && (
          <div className='flex flex-wrap gap-2'>
            <Button
              disabled={total !== 10000}
              onClick={() =>
                void save(
                  year.terms.map((term) => ({
                    term: term.id,
                    weight: Number(value(term)),
                  }))
                )
              }
            >
              {t('app.save')}
            </Button>
            <Button variant='outline' onClick={() => void save(null)}>
              {t('exams.termWeights.equal')}
            </Button>
          </div>
        )}
      </CardContent>
    </Card>
  )
}

function PassRulesCard({ rules }: { rules: PassRules }) {
  const { t } = useTranslation()
  const manage = useCan()('exams.manage')
  const client = useQueryClient()
  const [pass, setPass] = useState(String(rules.pass_mark))
  const [maxFailed, setMaxFailed] = useState(
    rules.max_failed_subjects === null ? '' : String(rules.max_failed_subjects)
  )
  const [showRank, setShowRank] = useState(rules.show_rank)
  const [parentsRank, setParentsRank] = useState(rules.parents_see_rank)
  const [template, setTemplate] = useState(rules.report_template)
  const [paper, setPaper] = useState(rules.paper)
  const [errors, setErrors] = useState<Record<string, string>>({})

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setErrors({})
    try {
      await examsApi.saveRules({
        pass_mark: Number(pass),
        max_failed_subjects: maxFailed === '' ? null : Number(maxFailed),
        show_rank: showRank,
        parents_see_rank: showRank && parentsRank,
        report_template: template,
        paper,
      })
      toast.success(t('exams.saved'))
      await client.invalidateQueries({ queryKey: ['exams', 'setup'] })
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0)
        setErrors(fieldErrors(err.errors))
      else failed(err, t('app.error'))
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <h2>{t('exams.rules.title')}</h2>
        </CardTitle>
      </CardHeader>
      <CardContent>
        <form className='grid max-w-md gap-3' onSubmit={save}>
          <div className='grid gap-1'>
            <Label htmlFor='pass-mark'>{t('exams.rules.passMark')}</Label>
            <Input
              id='pass-mark'
              type='number'
              inputMode='decimal'
              min={0}
              max={100}
              step={0.01}
              disabled={!manage}
              aria-invalid={!!errors.pass_mark}
              value={pass}
              onChange={(e) => setPass(e.target.value)}
            />
            {errors.pass_mark && (
              <p className='text-sm text-destructive' role='alert'>
                {errors.pass_mark}
              </p>
            )}
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='max-failed'>{t('exams.rules.maxFailed')}</Label>
            <Input
              id='max-failed'
              type='number'
              inputMode='numeric'
              min={0}
              max={30}
              disabled={!manage}
              aria-invalid={!!errors.max_failed_subjects}
              value={maxFailed}
              onChange={(e) => setMaxFailed(e.target.value)}
            />
            <p className='text-xs text-muted-foreground'>
              {t('exams.rules.maxFailedHelp')}
            </p>
            {errors.max_failed_subjects && (
              <p className='text-sm text-destructive' role='alert'>
                {errors.max_failed_subjects}
              </p>
            )}
          </div>
          <label className='flex items-center gap-2 text-sm'>
            <Switch
              checked={showRank}
              disabled={!manage}
              onCheckedChange={setShowRank}
            />
            {t('exams.rules.showRank')}
          </label>
          <label className='flex items-center gap-2 text-sm'>
            <Switch
              checked={showRank && parentsRank}
              disabled={!manage || !showRank}
              onCheckedChange={setParentsRank}
            />
            {t('exams.rules.parentsSeeRank')}
          </label>
          <div className='grid gap-1'>
            <Label htmlFor='report-template'>{t('exams.rules.template')}</Label>
            <Select
              value={template}
              disabled={!manage}
              onValueChange={(v) =>
                setTemplate(v as PassRules['report_template'])
              }
            >
              <SelectTrigger id='report-template'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {(['classic', 'modern', 'compact'] as const).map((k) => (
                  <SelectItem key={k} value={k}>
                    {t(`exams.rules.templates.${k}`)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='report-paper'>{t('exams.rules.paper')}</Label>
            <Select
              value={paper}
              disabled={!manage}
              onValueChange={(v) => setPaper(v as PassRules['paper'])}
            >
              <SelectTrigger id='report-paper'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='A4'>A4</SelectItem>
                <SelectItem value='Letter'>Letter</SelectItem>
              </SelectContent>
            </Select>
          </div>
          {manage && (
            <div>
              <Button type='submit'>{t('app.save')}</Button>
            </div>
          )}
        </form>
      </CardContent>
    </Card>
  )
}
