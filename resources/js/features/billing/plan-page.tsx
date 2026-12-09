import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, Download } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, downloadFile, get, post } from '@/lib/api'
import { useMe } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Separator } from '@/components/ui/separator'
import { Textarea } from '@/components/ui/textarea'
import { ContentSection } from '@/features/settings/components/content-section'
import { CloseSchool } from '@/features/tools/close-school'
import {
  type Invoice,
  type InvoiceStatus,
  PERIODS,
  type Period,
  type UsageRow,
  usd,
} from './billing-api'

interface PlanPrice {
  key: string
  name: string
  max_students: number | null
  max_branches: number | null
  prices: Record<Period, number>
  pack: Record<Period, number> | null
}

export interface BillingPage {
  plan: { key: string; name: string } | null
  period: Period | null
  packs: number
  ends_on: string | null
  grace_ends_on: string | null
  days_left: number | null
  read_only: boolean
  demo: boolean
  usage: UsageRow[]
  prices: PlanPrice[]
  invoices: Invoice[]
  request: {
    id: string
    plan: string
    period: Period
    packs: number
    created_at: string
  } | null
}

const MAX_PACKS = 200

/** The school owner's "Plan & billing" page (brief + D164). */
export function PlanAndBilling() {
  const { t } = useTranslation()
  const page = useQuery({
    queryKey: ['billing'],
    queryFn: () => get<BillingPage>('/billing'),
  })
  const data = page.data
  const me = useMe()
  const code = me?.schools.find((s) => s.id === me.current_school)?.code ?? ''

  return (
    <ContentSection title={t('billing.title')} desc={t('billing.desc')}>
      {!data ? (
        <p role='status'>{t('app.loading')}</p>
      ) : (
        <div className='space-y-8'>
          <CurrentPlan data={data} />
          <Separator />
          <AskForPlan data={data} />
          <Separator />
          <Invoices invoices={data.invoices} />
          {!data.demo && code && (
            <>
              <Separator />
              <CloseSchool code={code} />
            </>
          )}
        </div>
      )}
    </ContentSection>
  )
}

function CurrentPlan({ data }: { data: BillingPage }) {
  const { t } = useTranslation()
  const dates = useDates()
  const ended = data.days_left !== null && data.days_left < 0

  return (
    <section aria-labelledby='plan-title' className='space-y-3'>
      <h4 id='plan-title' className='font-medium'>
        {t('billing.yourPlan')}
      </h4>
      <div className='flex flex-wrap items-baseline gap-x-3 gap-y-1'>
        <span className='text-2xl font-semibold'>{data.plan?.name ?? '—'}</span>
        {data.period && (
          <span className='text-sm text-muted-foreground'>
            {t(`billing.period.${data.period}`)}
          </span>
        )}
        {data.packs > 0 && (
          <span className='text-sm text-muted-foreground'>
            {t('billing.packs', { count: data.packs })}
          </span>
        )}
      </div>
      <p className='text-sm'>
        {data.ends_on === null
          ? t('billing.noEnd')
          : t('billing.endsOn', { date: dates.day(data.ends_on) })}
        {data.days_left !== null && data.days_left >= 0 && (
          <span className='text-muted-foreground'>
            {' · '}
            {t('billing.daysLeft', { count: data.days_left })}
          </span>
        )}
      </p>
      {data.read_only ? (
        <Notice>{t('billing.readOnly')}</Notice>
      ) : (
        ended &&
        data.grace_ends_on && (
          <Notice>
            {t('billing.graceUntil', { date: dates.day(data.grace_ends_on) })}
          </Notice>
        )
      )}
      <h4 className='pt-2 font-medium'>{t('billing.usageTitle')}</h4>
      <dl className='grid grid-cols-1 gap-2 sm:grid-cols-2'>
        {data.usage.map((u) => {
          const over = u.limit !== null && u.used > u.limit
          return (
            <div key={u.key} className='min-w-0 rounded-md border p-3'>
              <dt className='text-sm text-muted-foreground'>
                {t(`billing.usage.${u.key}`)}
              </dt>
              <dd
                className={
                  over ? 'font-medium text-destructive' : 'font-medium'
                }
              >
                {u.limit === null
                  ? t('billing.usedNoLimit', { used: u.used.toLocaleString() })
                  : t('billing.usedOf', {
                      used: u.used.toLocaleString(),
                      limit: u.limit.toLocaleString(),
                    })}
              </dd>
            </div>
          )
        })}
      </dl>
    </section>
  )
}

function Notice({ children }: { children: React.ReactNode }) {
  return (
    <p
      role='status'
      className='flex gap-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100'
    >
      <AlertTriangle className='mt-0.5 size-4 shrink-0' aria-hidden />
      <span>{children}</span>
    </p>
  )
}

function AskForPlan({ data }: { data: BillingPage }) {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const first = data.prices[0]
  const [planKey, setPlanKey] = useState(
    data.plan && data.prices.some((p) => p.key === data.plan?.key)
      ? data.plan.key
      : (first?.key ?? '')
  )
  const [period, setPeriod] = useState<Period>(data.period ?? 'monthly')
  const [packs, setPacks] = useState(String(data.packs))
  const [message, setMessage] = useState('')
  const [sending, setSending] = useState(false)
  const plan = data.prices.find((p) => p.key === planKey)
  const packCount = /^\d{1,3}$/.test(packs.trim()) ? Number(packs.trim()) : -1
  const packsOk = plan?.pack ? packCount >= 0 && packCount <= MAX_PACKS : true
  const total = plan
    ? plan.prices[period] +
      (plan.pack && packCount > 0 ? plan.pack[period] * packCount : 0)
    : 0

  if (data.request) {
    return (
      <section aria-labelledby='ask-title' className='space-y-2'>
        <h4 id='ask-title' className='font-medium'>
          {t('billing.askTitle')}
        </h4>
        <p role='status' className='text-sm'>
          {t('billing.pending', {
            plan: data.request.plan,
            date: dates.date(data.request.created_at),
          })}
        </p>
      </section>
    )
  }

  async function send() {
    if (!plan) return
    setSending(true)
    try {
      await post('/billing/upgrade-requests', {
        plan: plan.key,
        period,
        packs: plan.pack ? packCount : 0,
        message: message.trim() || null,
      })
      toast.success(t('billing.sent'))
      await client.invalidateQueries({ queryKey: ['billing'] })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setSending(false)
    }
  }

  return (
    <section aria-labelledby='ask-title' className='space-y-4'>
      <div>
        <h4 id='ask-title' className='font-medium'>
          {t('billing.askTitle')}
        </h4>
        <p className='text-sm text-muted-foreground'>{t('billing.askDesc')}</p>
      </div>
      {data.demo ? (
        <p className='text-sm'>{t('billing.demo')}</p>
      ) : data.prices.length === 0 ? (
        <p className='text-sm'>{t('billing.noPlans')}</p>
      ) : (
        <>
          <div className='grid grid-cols-1 gap-4 sm:grid-cols-2'>
            <div className='min-w-0 space-y-2'>
              <Label htmlFor='ask-plan'>{t('billing.plan')}</Label>
              <Select value={planKey} onValueChange={setPlanKey}>
                <SelectTrigger id='ask-plan' className='w-full'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {data.prices.map((p) => (
                    <SelectItem key={p.key} value={p.key}>
                      {p.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className='min-w-0 space-y-2'>
              <Label htmlFor='ask-period'>{t('billing.periodLabel')}</Label>
              <Select
                value={period}
                onValueChange={(v) => setPeriod(v as Period)}
              >
                <SelectTrigger id='ask-period' className='w-full'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {PERIODS.map((p) => (
                    <SelectItem key={p} value={p}>
                      {t(`billing.period.${p}`)}
                      {plan ? ` · ${usd(plan.prices[p])}` : ''}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          </div>
          {plan?.pack && (
            <div className='space-y-2'>
              <Label htmlFor='ask-packs'>{t('billing.packsLabel')}</Label>
              <Input
                id='ask-packs'
                type='number'
                inputMode='numeric'
                min={0}
                max={MAX_PACKS}
                className='w-32'
                value={packs}
                aria-invalid={!packsOk}
                onChange={(e) => setPacks(e.target.value)}
              />
            </div>
          )}
          <div className='space-y-2'>
            <Label htmlFor='ask-message'>{t('billing.message')}</Label>
            <Textarea
              id='ask-message'
              value={message}
              maxLength={1000}
              onChange={(e) => setMessage(e.target.value)}
            />
          </div>
          <div className='flex flex-wrap items-center gap-3'>
            <Button
              onClick={() => void send()}
              disabled={!plan || !packsOk || sending}
            >
              {t('billing.send')}
            </Button>
            {plan && packsOk && (
              <span className='text-sm text-muted-foreground'>
                {t('billing.price', { price: usd(total) })}
              </span>
            )}
          </div>
        </>
      )}
    </section>
  )
}

const STATUS_VARIANT: Record<
  InvoiceStatus,
  'default' | 'secondary' | 'outline'
> = { unpaid: 'default', paid: 'secondary', void: 'outline' }

function Invoices({ invoices }: { invoices: Invoice[] }) {
  const { t } = useTranslation()
  const dates = useDates()

  const download = async (invoice: Invoice, kind: 'invoice' | 'receipt') => {
    const number =
      kind === 'receipt' ? (invoice.receipt_number ?? '') : invoice.number
    try {
      await downloadFile(
        `/billing/invoices/${invoice.id}/pdf?kind=${kind}`,
        `${number}.pdf`
      )
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    }
  }

  return (
    <section aria-labelledby='invoices-title' className='space-y-3'>
      <h4 id='invoices-title' className='font-medium'>
        {t('billing.invoicesTitle')}
      </h4>
      {invoices.length === 0 ? (
        <p className='text-sm text-muted-foreground'>
          {t('billing.noInvoices')}
        </p>
      ) : (
        <ul className='divide-y rounded-md border'>
          {invoices.map((i) => (
            <li
              key={i.id}
              className='flex flex-wrap items-center justify-between gap-2 p-3'
            >
              <div className='min-w-0'>
                <p className='font-medium'>
                  {i.number}{' '}
                  <Badge variant={STATUS_VARIANT[i.status]}>
                    {t(`billing.status.${i.status}`)}
                  </Badge>
                </p>
                <p className='text-sm text-muted-foreground'>
                  {i.plan} · {dates.day(i.starts_on)} – {dates.day(i.ends_on)}
                </p>
                <p className='text-sm'>{usd(i.total)}</p>
              </div>
              <div className='flex gap-2'>
                <Button
                  size='sm'
                  variant='outline'
                  aria-label={t('billing.downloadInvoice', {
                    number: i.number,
                  })}
                  onClick={() => void download(i, 'invoice')}
                >
                  <Download aria-hidden />
                  {t('billing.invoicePdf')}
                </Button>
                {i.receipt_number && (
                  <Button
                    size='sm'
                    variant='outline'
                    aria-label={t('billing.downloadReceipt', {
                      number: i.receipt_number,
                    })}
                    onClick={() => void download(i, 'receipt')}
                  >
                    <Download aria-hidden />
                    {t('billing.receiptPdf')}
                  </Button>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}
    </section>
  )
}
