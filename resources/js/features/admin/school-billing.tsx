import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, post } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import {
  type Invoice,
  PERIODS,
  type Period,
  type UsageRow,
  rateToText,
  usd,
} from '@/features/billing/billing-api'
import { InvoiceRows } from './billing'
import { adminDay } from './format'

interface SchoolBilling {
  region: 'A' | 'B' | 'C'
  period: Period | null
  packs: number
  ends_on: string | null
  grace_ends_on: string | null
  lapsed: boolean
  usage: UsageRow[]
  invoices: Invoice[]
}

interface Quote {
  lines: { label: string; quantity: number; unit: number; amount: number }[]
  subtotal: number
  tax_rate: number
  tax_name: string | null
  tax: number
  total: number
  starts_on: string
  ends_on: string
}

/** A school's plan, use and invoices in Super Admin, with "Activate or renew" (D164). */
export function AdminSchoolBilling({
  school,
  plans,
  demo,
}: {
  school: string
  plans: { key: string; name: string }[]
  /** The demo school is never billed: no button that can only fail. */
  demo: boolean
}) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  const billing = useQuery({
    queryKey: ['platform', 'school-billing', school],
    queryFn: () => get<SchoolBilling>(`/platform/schools/${school}/billing`),
  })
  const data = billing.data

  return (
    <Card className='min-w-0 lg:col-span-2'>
      <CardHeader className='flex flex-row flex-wrap items-center justify-between gap-2'>
        <CardTitle>{t('admin.billing.schoolCard')}</CardTitle>
        {!demo && (
          <Button size='sm' onClick={() => setOpen(true)} disabled={!data}>
            {t('admin.billing.activate')}
          </Button>
        )}
      </CardHeader>
      <CardContent className='space-y-4'>
        {!data ? (
          <p role='status'>{t('app.loading')}</p>
        ) : (
          <>
            <div className='space-y-1 text-sm'>
              {demo && <p>{t('billing.demo')}</p>}
              <p>
                {t('admin.billing.region1', { region: data.region })}
                {data.period && ` · ${t(`billing.period.${data.period}`)}`}
                {data.packs > 0 &&
                  ` · ${t('billing.packs', { count: data.packs })}`}
              </p>
              <p>
                {data.ends_on && data.grace_ends_on
                  ? t('admin.billing.paidUntil', {
                      date: adminDay(data.ends_on),
                      grace: adminDay(data.grace_ends_on),
                    })
                  : t('billing.noEnd')}
              </p>
              {data.lapsed && (
                <p className='text-destructive'>{t('admin.billing.lapsed')}</p>
              )}
              <p className='text-muted-foreground'>
                {data.usage
                  .map(
                    (u) =>
                      `${t(`billing.usage.${u.key}`)}: ${
                        u.limit === null
                          ? t('billing.usedNoLimit', { used: u.used })
                          : t('billing.usedOf', {
                              used: u.used,
                              limit: u.limit,
                            })
                      }`
                  )
                  .join(' · ')}
              </p>
            </div>
            {data.invoices.length === 0 ? (
              <p className='text-sm text-muted-foreground'>
                {t('billing.noInvoices')}
              </p>
            ) : (
              <InvoiceRows invoices={data.invoices} />
            )}
          </>
        )}
      </CardContent>
      {open && data && !demo && (
        <Activate
          school={school}
          plans={plans.filter((p) => p.key !== 'free')}
          initialPeriod={data.period ?? 'monthly'}
          initialPacks={data.packs}
          onClose={() => setOpen(false)}
        />
      )}
    </Card>
  )
}

function Activate({
  school,
  plans,
  initialPeriod,
  initialPacks,
  onClose,
}: {
  school: string
  plans: { key: string; name: string }[]
  initialPeriod: Period
  initialPacks: number
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [plan, setPlan] = useState(plans[0]?.key ?? '')
  const [period, setPeriod] = useState<Period>(initialPeriod)
  const [packs, setPacks] = useState(String(initialPacks))
  const [reason, setReason] = useState('')
  // Each answer keeps the choice it was for, so an old price is never shown as the current one.
  const [quote, setQuote] = useState<{
    key: string
    quote: Quote | null
    error: string | null
  } | null>(null)
  const [saving, setSaving] = useState(false)
  const packCount = /^\d{1,3}$/.test(packs.trim()) ? Number(packs.trim()) : null
  const choice = `${plan}|${period}|${packCount ?? ''}`
  const current = quote?.key === choice ? quote : null

  // The price and dates as the server works them out (prices, region, tax, renewals).
  useEffect(() => {
    if (!plan || packCount === null) return
    let stale = false
    const key = `${plan}|${period}|${packCount}`
    const id = setTimeout(() => {
      post<Quote>(`/platform/schools/${school}/billing/quote`, {
        plan,
        period,
        packs: packCount,
      })
        .then((q) => {
          if (!stale) setQuote({ key, quote: q, error: null })
        })
        .catch((e: unknown) => {
          if (stale) return
          setQuote({
            key,
            quote: null,
            error: e instanceof ApiError ? e.message : t('app.error'),
          })
        })
    }, 250)
    return () => {
      stale = true
      clearTimeout(id)
    }
  }, [school, plan, period, packCount, t])

  async function save() {
    if (packCount === null) return
    setSaving(true)
    try {
      const invoice = await post<Invoice>(
        `/platform/schools/${school}/billing/activate`,
        { plan, period, packs: packCount, reason: reason.trim() }
      )
      toast.success(t('admin.billing.made', { number: invoice.number }))
      await client.invalidateQueries({ queryKey: ['platform'] })
      onClose()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setSaving(false)
    }
  }

  const shown = current?.quote ?? null
  const ready = shown !== null && packCount !== null && !saving

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90svh] overflow-y-auto'>
        <DialogHeader>
          <DialogTitle>{t('admin.billing.activateTitle')}</DialogTitle>
          <DialogDescription>
            {t('admin.billing.activateDesc')}
          </DialogDescription>
        </DialogHeader>
        <div className='space-y-4'>
          <div className='grid grid-cols-1 gap-4 sm:grid-cols-2'>
            <div className='min-w-0 space-y-2'>
              <Label htmlFor='act-plan'>{t('billing.plan')}</Label>
              <Select value={plan} onValueChange={setPlan}>
                <SelectTrigger id='act-plan' className='w-full'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {plans.map((p) => (
                    <SelectItem key={p.key} value={p.key}>
                      {p.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className='min-w-0 space-y-2'>
              <Label htmlFor='act-period'>{t('billing.periodLabel')}</Label>
              <Select
                value={period}
                onValueChange={(v) => setPeriod(v as Period)}
              >
                <SelectTrigger id='act-period' className='w-full'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {PERIODS.map((p) => (
                    <SelectItem key={p} value={p}>
                      {t(`billing.period.${p}`)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          </div>
          <div className='space-y-2'>
            <Label htmlFor='act-packs'>{t('admin.billing.packs')}</Label>
            <Input
              id='act-packs'
              type='number'
              inputMode='numeric'
              min={0}
              max={200}
              className='w-32'
              value={packs}
              aria-invalid={packCount === null}
              onChange={(e) => setPacks(e.target.value)}
            />
          </div>
          <div role='status' aria-live='polite' className='text-sm'>
            {current?.error ? (
              <p className='text-destructive'>{current.error}</p>
            ) : (
              shown && (
                <div className='space-y-1 rounded-md border p-3'>
                  <p className='font-medium'>
                    {t('admin.billing.quote', {
                      from: adminDay(shown.starts_on),
                      to: adminDay(shown.ends_on),
                      total: usd(shown.total),
                    })}
                  </p>
                  {shown.lines.map((l) => (
                    <p key={l.label} className='text-muted-foreground'>
                      {l.label}
                      {l.quantity > 1 ? ` × ${l.quantity}` : ''}:{' '}
                      {usd(l.amount)}
                    </p>
                  ))}
                  {shown.tax_rate > 0 && (
                    <p className='text-muted-foreground'>
                      {t('admin.billing.subtotal', {
                        amount: usd(shown.subtotal),
                      })}{' '}
                      ·{' '}
                      {t('admin.billing.tax', {
                        name: `${shown.tax_name ?? ''} ${rateToText(shown.tax_rate)}%`,
                        amount: usd(shown.tax),
                      })}
                    </p>
                  )}
                </div>
              )
            )}
          </div>
          <div className='space-y-2'>
            <Label htmlFor='act-reason'>{t('admin.school.reason')}</Label>
            <Textarea
              id='act-reason'
              value={reason}
              maxLength={500}
              placeholder={t('admin.school.reasonHint')}
              onChange={(e) => setReason(e.target.value)}
            />
          </div>
        </div>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button
            onClick={() => void save()}
            disabled={!ready || reason.trim().length < 3}
          >
            {t('admin.billing.activate')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
