import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate } from '@tanstack/react-router'
import { CheckCircle2, Circle } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, get, post } from '@/lib/api'
import { moduleOn, useCan, useMe } from '@/lib/session'
import { cn } from '@/lib/utils'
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
import { ConfirmDialog } from '@/components/confirm-dialog'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { SchoolDateField } from '@/components/school-date-field'
import { splitTerms } from './terms'

interface School {
  name: string
  setup_completed: boolean
  settings: Record<string, unknown>
}

interface Year {
  id: string
  name: string
  is_current: boolean
  terms: unknown[]
}

/**
 * The setup wizard: every step in order, what is done, and the next thing to do.
 * Each step can be done here or on its own page, and changed later.
 */
export function SetupPage() {
  const { t } = useTranslation()
  const me = useMe()
  const can = useCan()
  const client = useQueryClient()
  const navigate = useNavigate()
  // The year and class steps need the right to change classes & years.
  const academic = moduleOn(me, 'academic') && can('academic.manage')
  const school = useQuery({
    queryKey: ['school'],
    queryFn: () => get<School>('/school'),
  })
  const years = useQuery({
    queryKey: ['academic', 'years'],
    queryFn: () => get<{ data: Year[] }>('/academic/years'),
    enabled: academic,
  })
  const classes = useQuery({
    queryKey: ['academic', 'classes'],
    queryFn: () =>
      get<{ data: { id: string; is_sample?: boolean }[] }>('/academic/classes'),
    enabled: academic,
  })
  const [finishing, setFinishing] = useState(false)

  if (!school.data) return null

  // Steps are numbered in the order shown, so a hidden step leaves no gap.
  let shown = 0
  const next = () => ++shown

  const levels =
    (school.data.settings['school.levels'] as string[] | undefined) ?? []
  const currentYear = years.data?.data.find((y) => y.is_current)
  const done = {
    details: true,
    levels: levels.length > 0,
    year: currentYear !== undefined,
    classes: (classes.data?.data.length ?? 0) > 0,
    numbers: true,
  }
  const refresh = () => client.invalidateQueries()
  const failed = (e: unknown) =>
    toast.error(e instanceof ApiError ? e.message : t('app.error'))

  async function finish() {
    setFinishing(true)
    try {
      await post('/school/setup/complete')
      await refresh()
      toast.success(t('setup.finished'))
      await navigate({ to: '/' })
    } catch (e) {
      failed(e)
    } finally {
      setFinishing(false)
    }
  }

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('setup.title')}
          description={t('setup.description')}
        />
        <ol className='grid gap-4' aria-label={t('setup.steps')}>
          <Step
            n={next()}
            done={done.details}
            title={t('setup.details')}
            text={t('setup.detailsText')}
          >
            <Button variant='outline' asChild>
              <Link to='/settings'>{t('setup.check')}</Link>
            </Button>
          </Step>
          <Step
            n={next()}
            done={done.levels}
            title={t('setup.levels')}
            text={t('setup.levelsText')}
          >
            <Button variant={done.levels ? 'outline' : 'default'} asChild>
              <Link to='/settings/levels'>
                {done.levels ? t('setup.change') : t('setup.choose')}
              </Link>
            </Button>
          </Step>
          {can('branches.manage') && (
            <Step
              n={next()}
              done
              optional
              title={t('setup.branches')}
              text={t('setup.branchesText')}
            >
              <Button variant='outline' asChild>
                <Link to='/branches'>{t('setup.open')}</Link>
              </Button>
            </Step>
          )}
          {academic && (
            <Step
              n={next()}
              done={done.year}
              title={t('setup.year')}
              text={
                done.year
                  ? t('setup.yearDone', { name: currentYear?.name ?? '' })
                  : t('setup.yearText')
              }
            >
              {done.year ? (
                <Button variant='outline' asChild>
                  <Link to='/academic'>{t('setup.change')}</Link>
                </Button>
              ) : (
                <YearForm onDone={refresh} />
              )}
            </Step>
          )}
          {academic && (
            <Step
              n={next()}
              done={done.classes}
              title={t('setup.classes')}
              text={t('setup.classesText')}
            >
              <SampleButtons
                hasClasses={done.classes}
                hasLevels={done.levels}
                onDone={refresh}
                onFailed={failed}
              />
            </Step>
          )}
          <Step
            n={next()}
            done={done.numbers}
            title={t('setup.numbers')}
            text={t('setup.numbersText')}
          >
            <Button variant='outline' asChild>
              <Link to='/settings/school-security'>{t('setup.check')}</Link>
            </Button>
          </Step>
          {moduleOn(me, 'timetable') && (
            <Step
              n={next()}
              done
              optional
              title={t('setup.bells')}
              text={t('setup.bellsText')}
            >
              <Button variant='outline' asChild>
                <Link to='/timetable'>{t('setup.open')}</Link>
              </Button>
            </Step>
          )}
        </ol>
        <Card>
          <CardContent className='flex flex-wrap items-center justify-between gap-3'>
            <p className='text-sm text-muted-foreground'>
              {school.data.setup_completed
                ? t('setup.alreadyDone')
                : t('setup.finishText')}
            </p>
            <Button
              disabled={
                finishing || !done.levels || school.data.setup_completed
              }
              onClick={() => void finish()}
            >
              {t('setup.finish')}
            </Button>
          </CardContent>
        </Card>
      </Main>
    </>
  )
}

function Step({
  n,
  done,
  optional = false,
  title,
  text,
  children,
}: {
  n: number
  done: boolean
  optional?: boolean
  title: string
  text: string
  children: React.ReactNode
}) {
  const { t } = useTranslation()
  return (
    <li>
      <Card className={cn(!done && 'border-primary/40')}>
        <CardHeader className='flex flex-row items-start gap-3'>
          {done ? (
            <CheckCircle2
              className='mt-0.5 size-5 shrink-0 text-emerald-600'
              aria-label={t('setup.done')}
              role='img'
            />
          ) : (
            <Circle
              className='mt-0.5 size-5 shrink-0 text-muted-foreground'
              aria-label={t('setup.todo')}
              role='img'
            />
          )}
          <div className='grid gap-1'>
            <CardTitle>
              <h2>
                {n}. {title}
                {optional && (
                  <span className='ms-2 text-sm font-normal text-muted-foreground'>
                    {t('setup.optional')}
                  </span>
                )}
              </h2>
            </CardTitle>
            <p className='text-sm text-muted-foreground'>{text}</p>
          </div>
        </CardHeader>
        <CardContent className='ps-14'>{children}</CardContent>
      </Card>
    </li>
  )
}

function YearForm({ onDone }: { onDone: () => Promise<unknown> }) {
  const { t } = useTranslation()
  const [name, setName] = useState('')
  const [startsOn, setStartsOn] = useState('')
  const [endsOn, setEndsOn] = useState('')
  const [terms, setTerms] = useState('2')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    try {
      const year = await post<{ id: string }>('/academic/years', {
        name,
        starts_on: startsOn,
        ends_on: endsOn,
      })
      // Terms of about equal length; they can be changed later on the Classes & years page.
      for (const term of splitTerms(startsOn, endsOn, Number(terms))) {
        await post(`/academic/years/${year.id}/terms`, {
          name: t('setup.termName', { n: term.n }),
          starts_on: term.starts_on,
          ends_on: term.ends_on,
        })
      }
      await onDone()
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0) {
        setErrors(
          Object.fromEntries(
            Object.entries(err.errors).map(([k, m]) => [k, m[0] ?? ''])
          )
        )
      } else {
        toast.error(err instanceof ApiError ? err.message : t('app.error'))
      }
    } finally {
      setBusy(false)
    }
  }

  return (
    <form
      onSubmit={(e) => void save(e)}
      noValidate
      className='grid max-w-2xl gap-3'
    >
      <div className='grid gap-1'>
        <Label htmlFor='setup-year-name'>{t('setup.yearName')}</Label>
        <Input
          id='setup-year-name'
          value={name}
          placeholder='2026/2027'
          maxLength={40}
          onChange={(e) => setName(e.target.value)}
        />
        {errors.name && (
          <p className='text-sm text-destructive'>{errors.name}</p>
        )}
      </div>
      <div className='grid gap-3 sm:grid-cols-2'>
        <div className='grid gap-1'>
          <Label htmlFor='setup-year-start'>{t('setup.yearStart')}</Label>
          <SchoolDateField
            id='setup-year-start'
            value={startsOn}
            onChange={setStartsOn}
            invalid={Boolean(errors.starts_on)}
          />
          {errors.starts_on && (
            <p className='text-sm text-destructive'>{errors.starts_on}</p>
          )}
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='setup-year-end'>{t('setup.yearEnd')}</Label>
          <SchoolDateField
            id='setup-year-end'
            value={endsOn}
            onChange={setEndsOn}
            invalid={Boolean(errors.ends_on)}
          />
          {errors.ends_on && (
            <p className='text-sm text-destructive'>{errors.ends_on}</p>
          )}
        </div>
      </div>
      <div className='grid gap-1 sm:max-w-xs'>
        <Label htmlFor='setup-terms'>{t('setup.terms')}</Label>
        <Select value={terms} onValueChange={setTerms}>
          <SelectTrigger id='setup-terms'>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {['0', '2', '3', '4'].map((n) => (
              <SelectItem key={n} value={n}>
                {n === '0'
                  ? t('setup.noTerms')
                  : t('setup.nTerms', { count: Number(n) })}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      <Button type='submit' className='justify-self-start' disabled={busy}>
        {t('setup.addYear')}
      </Button>
    </form>
  )
}

function SampleButtons({
  hasClasses,
  hasLevels,
  onDone,
  onFailed,
}: {
  hasClasses: boolean
  hasLevels: boolean
  onDone: () => Promise<unknown>
  onFailed: (e: unknown) => void
}) {
  const { t } = useTranslation()
  const [removing, setRemoving] = useState(false)
  const [busy, setBusy] = useState(false)

  const run = (work: () => Promise<unknown>, message: string) => {
    setBusy(true)
    work()
      .then(onDone)
      .then(() => toast.success(message))
      .catch(onFailed)
      .finally(() => setBusy(false))
  }

  return (
    <div className='flex flex-wrap gap-2'>
      {!hasClasses && (
        <Button
          disabled={busy || !hasLevels}
          onClick={() =>
            run(() => post('/academic/sample'), t('setup.sampleAdded'))
          }
        >
          {t('setup.addSample')}
        </Button>
      )}
      {hasClasses && (
        <Button
          variant='outline'
          disabled={busy}
          onClick={() => setRemoving(true)}
        >
          {t('setup.removeSample')}
        </Button>
      )}
      <Button variant='outline' asChild>
        <Link to='/academic'>
          {hasClasses ? t('setup.change') : t('setup.ownClasses')}
        </Link>
      </Button>
      {!hasLevels && !hasClasses && (
        <p className='w-full text-xs text-muted-foreground'>
          {t('setup.levelsFirst')}
        </p>
      )}
      <ConfirmDialog
        open={removing}
        onOpenChange={setRemoving}
        title={t('setup.removeSample')}
        desc={t('setup.removeSampleText')}
        destructive
        confirmText={t('setup.removeSample')}
        handleConfirm={() => {
          setRemoving(false)
          run(() => del('/academic/sample'), t('setup.sampleRemoved'))
        }}
      />
    </div>
  )
}
