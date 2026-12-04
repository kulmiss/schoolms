import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useDates } from '@/lib/use-dates'
import { cn } from '@/lib/utils'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { fraudApi, type FraudAlertRow, type FraudLimits } from './api'

/** What one alert says, in simple words. */
function useAlertText() {
  const { t } = useTranslation()
  return (a: FraudAlertRow): string => {
    const params = { name: a.who, label: a.label ?? '', ...a.details }
    if (a.kind === 'mark_change' && Number(a.details.pass_fail) === 1) {
      return t('fraud.text.mark_pass_fail', params)
    }
    return t(`fraud.text.${a.kind}`, params)
  }
}

function Limits() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const limits = useQuery({
    queryKey: ['fraud', 'limits'],
    queryFn: fraudApi.limits,
  })
  const [form, setForm] = useState<Record<keyof FraudLimits, string> | null>(
    null
  )
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    if (limits.data && form === null) {
      setForm({
        mark_points: String(limits.data.mark_points),
        deletions_per_hour: String(limits.data.deletions_per_hour),
        voids_per_day: String(limits.data.voids_per_day),
      })
    }
  }, [limits.data, form])

  if (!form) return null

  const fields: {
    key: keyof FraudLimits
    label: string
    min: number
    max: number
  }[] = [
    {
      key: 'mark_points',
      label: t('fraud.limits.markPoints'),
      min: 1,
      max: 100,
    },
    {
      key: 'deletions_per_hour',
      label: t('fraud.limits.deletions'),
      min: 2,
      max: 500,
    },
    { key: 'voids_per_day', label: t('fraud.limits.voids'), min: 2, max: 100 },
  ]

  const save = async () => {
    setSaving(true)
    setErrors({})
    try {
      const saved = await fraudApi.saveLimits({
        mark_points: Number(form.mark_points),
        deletions_per_hour: Number(form.deletions_per_hour),
        voids_per_day: Number(form.voids_per_day),
      })
      client.setQueryData(['fraud', 'limits'], saved)
      toast.success(t('fraud.limits.saved'))
    } catch (e) {
      if (e instanceof ApiError) {
        setErrors(
          Object.fromEntries(
            fields.map((f) => [f.key, e.firstError(f.key) ?? ''])
          )
        )
        toast.error(e.message)
      } else {
        toast.error(t('app.error'))
      }
    } finally {
      setSaving(false)
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className='text-base'>{t('fraud.limits.title')}</CardTitle>
        <CardDescription>{t('fraud.limits.help')}</CardDescription>
      </CardHeader>
      <CardContent className='grid grid-cols-1 gap-4 sm:grid-cols-3'>
        {fields.map((f) => (
          <div key={f.key} className='grid min-w-0 gap-1.5'>
            <Label htmlFor={`fraud-${f.key}`}>{f.label}</Label>
            <Input
              id={`fraud-${f.key}`}
              type='number'
              inputMode='numeric'
              min={f.min}
              max={f.max}
              value={form[f.key]}
              aria-invalid={errors[f.key] ? true : undefined}
              onChange={(e) => setForm({ ...form, [f.key]: e.target.value })}
            />
            {errors[f.key] && (
              <p className='text-sm text-destructive'>{errors[f.key]}</p>
            )}
          </div>
        ))}
        <div className='sm:col-span-3'>
          <Button type='button' onClick={save} disabled={saving}>
            {t('fraud.limits.save')}
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}

/** The owner's fraud alerts (D163): newest first, mark as seen, and the limits. */
export function FraudPage() {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const text = useAlertText()
  const [page, setPage] = useState(1)
  const list = useQuery({
    queryKey: ['fraud', 'list', page],
    queryFn: () => fraudApi.list(page),
  })
  const refresh = () =>
    client.invalidateQueries({ queryKey: ['fraud', 'list'] })

  const seen = async (id: string) => {
    try {
      await fraudApi.seen(id)
      await refresh()
    } catch {
      toast.error(t('app.error'))
    }
  }
  const seenAll = async () => {
    try {
      await fraudApi.seenAll()
      await refresh()
    } catch {
      toast.error(t('app.error'))
    }
  }

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('fraud.title')}
          description={t('fraud.description')}
        />
        <Card>
          <CardHeader className='flex flex-row flex-wrap items-center justify-between gap-2'>
            <CardTitle className='text-base'>
              {t('fraud.alerts')}{' '}
              {list.data && list.data.unseen > 0 && (
                <Badge variant='destructive'>
                  {t('fraud.unseen', { count: list.data.unseen })}
                </Badge>
              )}
            </CardTitle>
            {list.data && list.data.unseen > 0 && (
              <Button
                type='button'
                variant='outline'
                size='sm'
                onClick={seenAll}
              >
                {t('fraud.seenAll')}
              </Button>
            )}
          </CardHeader>
          <CardContent>
            {list.isPending ? (
              <p className='text-sm text-muted-foreground'>
                {t('app.loading')}
              </p>
            ) : list.isError ? (
              <p role='alert' className='text-sm text-destructive'>
                {t('app.error')}
              </p>
            ) : list.data.data.length === 0 ? (
              <p className='text-sm text-muted-foreground'>{t('fraud.none')}</p>
            ) : (
              <ul className='grid grid-cols-1 divide-y'>
                {list.data.data.map((a) => (
                  <li
                    key={a.id}
                    className='flex flex-wrap items-start justify-between gap-2 py-3'
                  >
                    <div
                      className={cn(
                        'grid min-w-0 gap-0.5',
                        a.seen && 'text-muted-foreground'
                      )}
                    >
                      <span className='text-sm [overflow-wrap:anywhere]'>
                        {text(a)}
                      </span>
                      <span className='text-xs text-muted-foreground'>
                        {dates.dateTime(a.at)}
                      </span>
                    </div>
                    {!a.seen && (
                      <Button
                        type='button'
                        variant='ghost'
                        size='sm'
                        onClick={() => seen(a.id)}
                      >
                        {t('fraud.seen')}
                      </Button>
                    )}
                  </li>
                ))}
              </ul>
            )}
            {list.data && list.data.meta.pages > 1 && (
              <div className='mt-3 flex items-center gap-2'>
                <Button
                  type='button'
                  variant='outline'
                  size='sm'
                  disabled={page <= 1}
                  onClick={() => setPage(page - 1)}
                >
                  {t('fraud.newer')}
                </Button>
                <Button
                  type='button'
                  variant='outline'
                  size='sm'
                  disabled={page >= list.data.meta.pages}
                  onClick={() => setPage(page + 1)}
                >
                  {t('fraud.older')}
                </Button>
              </div>
            )}
          </CardContent>
        </Card>
        <Limits />
      </Main>
    </>
  )
}
