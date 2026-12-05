import { useEffect, useRef } from 'react'
import { Link } from '@tanstack/react-router'
import { CheckCircle2, Circle, Compass, EyeOff } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import {
  runsInstalled,
  startTour,
  useOnboarding,
  useSaveOnboarding,
  type OnboardingStep,
} from './onboarding-api'

/**
 * "Getting started" (brief §3): the person's first steps, ticked from real data. Shown until
 * everything is done or the person hides it (the person's menu shows it again).
 */
export function GettingStarted() {
  const { t } = useTranslation()
  const query = useOnboarding()
  const save = useSaveOnboarding()
  const told = useRef(false)
  const data = query.data
  const installed =
    data?.steps.some((s) => s.key === 'core.install' && s.done) ?? true

  // Opened from the home screen: the app is installed, so tick that step once.
  const { mutate: saveOnboarding } = save
  useEffect(() => {
    if (!installed && !told.current && runsInstalled()) {
      told.current = true
      saveOnboarding({ done: 'install' })
    }
  }, [installed, saveOnboarding])

  if (!data || data.hidden) return null
  const left = data.steps.filter((s) => !s.done).length
  if (left === 0) return null
  const done = data.steps.length - left

  return (
    <Card aria-labelledby='getting-started-title'>
      <CardHeader className='flex flex-row flex-wrap items-start justify-between gap-2'>
        <div className='min-w-0 space-y-1'>
          <CardTitle id='getting-started-title'>
            <h2>{t('onboarding.title')}</h2>
          </CardTitle>
          <CardDescription>
            {t('onboarding.progress', { done, total: data.steps.length })}
          </CardDescription>
        </div>
        <Button
          variant='ghost'
          size='sm'
          onClick={() => save.mutate({ hidden: true })}
          disabled={save.isPending}
        >
          <EyeOff />
          {t('onboarding.hide')}
        </Button>
      </CardHeader>
      <CardContent>
        <div
          className='mb-4 h-2 overflow-hidden rounded-full bg-muted'
          role='progressbar'
          aria-label={t('onboarding.title')}
          aria-valuemin={0}
          aria-valuemax={data.steps.length}
          aria-valuenow={done}
        >
          <div
            className='h-full rounded-full bg-primary transition-[width]'
            style={{ width: `${(done / data.steps.length) * 100}%` }}
          />
        </div>
        <ul className='grid gap-2 sm:grid-cols-2'>
          {data.steps.map((step) => (
            <StepRow key={step.key} step={step} />
          ))}
        </ul>
      </CardContent>
    </Card>
  )
}

function StepRow({ step }: { step: OnboardingStep }) {
  const { t } = useTranslation()
  const save = useSaveOnboarding()
  const label = t(`onboarding.steps.${step.key}`)

  return (
    <li className='flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border p-3'>
      {step.done ? (
        <CheckCircle2
          className='size-5 shrink-0 text-emerald-600 dark:text-emerald-400'
          aria-hidden
        />
      ) : (
        <Circle className='size-5 shrink-0 text-muted-foreground' aria-hidden />
      )}
      <span
        className={
          step.done
            ? 'min-w-0 flex-1 basis-40 text-muted-foreground line-through'
            : 'min-w-0 flex-1 basis-40'
        }
      >
        <span className='sr-only'>
          {step.done ? t('onboarding.done') : t('onboarding.todo')}:{' '}
        </span>
        {label}
      </span>
      {!step.done && step.key === 'core.tour' && (
        <Button size='sm' onClick={startTour}>
          <Compass />
          {t('onboarding.start')}
        </Button>
      )}
      {!step.done && step.key === 'core.install' && (
        <div className='flex flex-wrap gap-1'>
          <Button size='sm' variant='outline' asChild>
            <a href={step.link ?? '/help'} target='_blank' rel='noopener'>
              {t('onboarding.how')}
            </a>
          </Button>
          <Button
            size='sm'
            variant='ghost'
            onClick={() => save.mutate({ done: 'install' })}
            disabled={save.isPending}
          >
            {t('onboarding.installed')}
          </Button>
        </div>
      )}
      {!step.done && step.link && step.key !== 'core.install' && (
        <Button size='sm' variant='outline' asChild>
          <Link to={step.link}>
            {t('onboarding.open')}
            <span className='sr-only'>: {label}</span>
          </Link>
        </Button>
      )}
    </li>
  )
}
