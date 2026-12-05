import { useEffect, useState } from 'react'
import {
  useInfiniteQuery,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'
import { Link } from '@tanstack/react-router'
import { Download } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, downloadFile, get, post, put } from '@/lib/api'
import { platformCan } from '@/lib/platform'
import { useMe } from '@/lib/session'
import { Badge } from '@/components/ui/badge'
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Textarea } from '@/components/ui/textarea'
import {
  type Invoice,
  type InvoiceStatus,
  type Period,
  rateToText,
  textToRate,
  usd,
} from '@/features/billing/billing-api'
import { AdminPage } from './admin-page'
import { adminDate, adminDay } from './format'

export interface AdminInvoice extends Invoice {
  school: { id: string; name: string; code: string } | null
}

interface InvoicePage {
  data: AdminInvoice[]
  meta: { current_page: number; last_page: number; total: number }
}

interface UpgradeRequest {
  id: string
  school: {
    id: string
    name: string
    code: string
    country: string | null
  } | null
  plan: { key: string; name: string } | null
  period: Period
  packs: number
  message: string | null
  by: { name: string; email: string | null } | null
  status: 'open' | 'done' | 'declined'
  created_at: string
}

interface Company {
  name: string
  address: string
  email: string
  phone: string
  tax_id: string
  tax_name: string
  tax_rate: number
}

const STATUSES: InvoiceStatus[] = ['unpaid', 'paid', 'void']
const METHODS = ['bank', 'mobile', 'card', 'cash', 'other'] as const
const STATUS_VARIANT: Record<
  InvoiceStatus,
  'default' | 'secondary' | 'outline'
> = { unpaid: 'default', paid: 'secondary', void: 'outline' }

/** Super Admin billing: invoices, upgrade requests, company details and regions (D164). */
export function AdminBilling() {
  const { t } = useTranslation()
  const me = useMe()
  const settings = platformCan(me, 'plans.manage')

  return (
    <AdminPage
      title={t('admin.billing.title')}
      description={t('admin.billing.description')}
    >
      <Tabs defaultValue='invoices' className='min-w-0'>
        <TabsList className='max-w-full justify-start overflow-x-auto'>
          <TabsTrigger value='invoices'>
            {t('admin.billing.tabs.invoices')}
          </TabsTrigger>
          <TabsTrigger value='requests'>
            {t('admin.billing.tabs.requests')}
          </TabsTrigger>
          {settings && (
            <TabsTrigger value='settings'>
              {t('admin.billing.tabs.settings')}
            </TabsTrigger>
          )}
        </TabsList>
        <TabsContent value='invoices' className='min-w-0'>
          <InvoiceList />
        </TabsContent>
        <TabsContent value='requests'>
          <RequestList />
        </TabsContent>
        {settings && (
          <TabsContent value='settings'>
            <BillingSettings />
          </TabsContent>
        )}
      </Tabs>
    </AdminPage>
  )
}

function InvoiceList() {
  const { t } = useTranslation()
  const [typed, setTyped] = useState('')
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('all')

  useEffect(() => {
    const id = setTimeout(() => setSearch(typed.trim()), 300)
    return () => clearTimeout(id)
  }, [typed])

  const invoices = useInfiniteQuery({
    queryKey: ['platform', 'invoices', search, status],
    initialPageParam: 1,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ page: String(pageParam) })
      if (search) params.set('search', search)
      if (status !== 'all') params.set('status', status)
      return get<InvoicePage>(`/platform/billing/invoices?${params.toString()}`)
    },
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page
        ? last.meta.current_page + 1
        : undefined,
  })
  const rows = invoices.data?.pages.flatMap((p) => p.data) ?? []

  return (
    <div className='space-y-4'>
      <div className='flex flex-wrap items-center gap-2'>
        <Input
          value={typed}
          onChange={(e) => setTyped(e.target.value)}
          placeholder={t('admin.billing.search')}
          aria-label={t('admin.billing.search')}
          className='w-full sm:w-72'
        />
        <Select value={status} onValueChange={setStatus}>
          <SelectTrigger
            className='w-40'
            aria-label={t('admin.schools.status')}
          >
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value='all'>{t('admin.billing.all')}</SelectItem>
            {STATUSES.map((s) => (
              <SelectItem key={s} value={s}>
                {t(`billing.status.${s}`)}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      {invoices.isLoading ? (
        <p role='status'>{t('app.loading')}</p>
      ) : rows.length === 0 ? (
        <p className='text-sm text-muted-foreground'>
          {t('admin.billing.noInvoices')}
        </p>
      ) : (
        <InvoiceRows invoices={rows} />
      )}
      {invoices.hasNextPage && (
        <Button
          variant='outline'
          onClick={() => void invoices.fetchNextPage()}
          disabled={invoices.isFetchingNextPage}
        >
          {t('recycle.more')}
        </Button>
      )}
    </div>
  )
}

/** Invoice rows with their actions; used on the billing page and on a school's page. */
export function InvoiceRows({
  invoices,
}: {
  invoices: AdminInvoice[] | Invoice[]
}) {
  const { t } = useTranslation()
  const [paying, setPaying] = useState<Invoice | null>(null)
  const [voiding, setVoiding] = useState<Invoice | null>(null)

  const download = async (invoice: Invoice, kind: 'invoice' | 'receipt') => {
    const number =
      kind === 'receipt' ? (invoice.receipt_number ?? '') : invoice.number
    try {
      await downloadFile(
        `/platform/billing/invoices/${invoice.id}/pdf?kind=${kind}`,
        `${number}.pdf`
      )
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    }
  }

  return (
    <>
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
                {i.receipt_number && (
                  <span className='ms-2 text-sm text-muted-foreground'>
                    {i.receipt_number}
                  </span>
                )}
              </p>
              {'school' in i && i.school && (
                <Link
                  to='/admin/schools/$id'
                  params={{ id: i.school.id }}
                  className='text-sm underline-offset-4 hover:underline'
                >
                  {i.school.name} ({i.school.code})
                </Link>
              )}
              <p className='text-sm text-muted-foreground'>
                {i.plan} · {adminDay(i.starts_on)} – {adminDay(i.ends_on)} ·{' '}
                {t('admin.billing.issued')} {adminDay(i.issued_on)}
              </p>
              <p className='text-sm'>
                {usd(i.total)}
                {i.void_reason && (
                  <span className='text-muted-foreground'>
                    {' · '}
                    {i.void_reason}
                  </span>
                )}
              </p>
            </div>
            <div className='flex flex-wrap gap-2'>
              <Button
                size='sm'
                variant='outline'
                aria-label={t('billing.downloadInvoice', { number: i.number })}
                onClick={() => void download(i, 'invoice')}
              >
                <Download aria-hidden />
                {t('admin.billing.pdf')}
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
              {i.status === 'unpaid' && (
                <>
                  <Button size='sm' onClick={() => setPaying(i)}>
                    {t('admin.billing.markPaid')}
                  </Button>
                  <Button
                    size='sm'
                    variant='outline'
                    onClick={() => setVoiding(i)}
                  >
                    {t('admin.billing.void')}
                  </Button>
                </>
              )}
            </div>
          </li>
        ))}
      </ul>
      {paying && <MarkPaid invoice={paying} onClose={() => setPaying(null)} />}
      {voiding && (
        <VoidInvoice invoice={voiding} onClose={() => setVoiding(null)} />
      )}
    </>
  )
}

function today(): string {
  const d = new Date()
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

function MarkPaid({
  invoice,
  onClose,
}: {
  invoice: Invoice
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [paidOn, setPaidOn] = useState(today())
  const [method, setMethod] = useState<string>('bank')
  const [reference, setReference] = useState('')
  const [saving, setSaving] = useState(false)

  async function save() {
    setSaving(true)
    try {
      await post(`/platform/billing/invoices/${invoice.id}/paid`, {
        paid_on: paidOn,
        method,
        reference: reference.trim() || null,
      })
      toast.success(t('app.saved'))
      await client.invalidateQueries({ queryKey: ['platform'] })
      onClose()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>
            {t('admin.billing.markPaidTitle', { number: invoice.number })}
          </DialogTitle>
          <DialogDescription>{usd(invoice.total)}</DialogDescription>
        </DialogHeader>
        <div className='space-y-4'>
          <div className='space-y-2'>
            <Label htmlFor='paid-on'>{t('admin.billing.paidOn')}</Label>
            <Input
              id='paid-on'
              type='date'
              value={paidOn}
              min={invoice.issued_on}
              onChange={(e) => setPaidOn(e.target.value)}
            />
          </div>
          <div className='space-y-2'>
            <Label htmlFor='paid-method'>{t('admin.billing.method')}</Label>
            <Select value={method} onValueChange={setMethod}>
              <SelectTrigger id='paid-method' className='w-full'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {METHODS.map((m) => (
                  <SelectItem key={m} value={m}>
                    {t(`admin.billing.methods.${m}`)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className='space-y-2'>
            <Label htmlFor='paid-ref'>{t('admin.billing.reference')}</Label>
            <Input
              id='paid-ref'
              value={reference}
              maxLength={100}
              onChange={(e) => setReference(e.target.value)}
            />
          </div>
        </div>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button
            onClick={() => void save()}
            disabled={saving || !/^\d{4}-\d{2}-\d{2}$/.test(paidOn)}
          >
            {t('admin.billing.markPaid')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function VoidInvoice({
  invoice,
  onClose,
}: {
  invoice: Invoice
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [reason, setReason] = useState('')
  const [saving, setSaving] = useState(false)

  async function save() {
    setSaving(true)
    try {
      await post(`/platform/billing/invoices/${invoice.id}/void`, {
        reason: reason.trim(),
      })
      toast.success(t('app.saved'))
      await client.invalidateQueries({ queryKey: ['platform'] })
      onClose()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>
            {t('admin.billing.voidTitle', { number: invoice.number })}
          </DialogTitle>
          <DialogDescription>{t('admin.billing.voidDesc')}</DialogDescription>
        </DialogHeader>
        <div className='space-y-2'>
          <Label htmlFor='void-reason'>{t('admin.billing.reason')}</Label>
          <Textarea
            id='void-reason'
            value={reason}
            maxLength={500}
            onChange={(e) => setReason(e.target.value)}
          />
        </div>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button
            variant='destructive'
            onClick={() => void save()}
            disabled={saving || reason.trim().length < 3}
          >
            {t('admin.billing.void')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function RequestList() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [status, setStatus] = useState('open')
  const requests = useQuery({
    queryKey: ['platform', 'requests', status],
    queryFn: () =>
      get<{ data: UpgradeRequest[] }>(
        `/platform/billing/requests${status === 'all' ? '' : `?status=${status}`}`
      ),
  })

  async function answer(id: string, answer: 'done' | 'declined') {
    try {
      await post(`/platform/billing/requests/${id}`, { status: answer })
      toast.success(t('app.saved'))
      await client.invalidateQueries({ queryKey: ['platform', 'requests'] })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    }
  }

  const rows = requests.data?.data ?? []

  return (
    <div className='space-y-4'>
      <Select value={status} onValueChange={setStatus}>
        <SelectTrigger className='w-40' aria-label={t('admin.schools.status')}>
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value='open'>
            {t('admin.billing.requests.open')}
          </SelectItem>
          <SelectItem value='done'>
            {t('admin.billing.requests.doneStatus')}
          </SelectItem>
          <SelectItem value='declined'>
            {t('admin.billing.requests.declined')}
          </SelectItem>
          <SelectItem value='all'>{t('admin.billing.all')}</SelectItem>
        </SelectContent>
      </Select>
      {requests.isLoading ? (
        <p role='status'>{t('app.loading')}</p>
      ) : rows.length === 0 ? (
        <p className='text-sm text-muted-foreground'>
          {t('admin.billing.requests.empty')}
        </p>
      ) : (
        <ul className='divide-y rounded-md border'>
          {rows.map((r) => (
            <li
              key={r.id}
              className='flex flex-wrap items-start justify-between gap-2 p-3'
            >
              <div className='min-w-0 space-y-1'>
                {r.school && (
                  <Link
                    to='/admin/schools/$id'
                    params={{ id: r.school.id }}
                    className='font-medium underline-offset-4 hover:underline'
                  >
                    {r.school.name} ({r.school.code} · {r.school.country ?? '—'}
                    )
                  </Link>
                )}
                <p className='text-sm'>
                  {t('admin.billing.requests.asks')} {r.plan?.name ?? '—'} ·{' '}
                  {t(`billing.period.${r.period}`)}
                  {r.packs > 0 &&
                    ` · ${t('billing.packs', { count: r.packs })}`}
                </p>
                <p className='text-sm text-muted-foreground'>
                  {t('admin.billing.requests.from')} {r.by?.name ?? '—'}
                  {r.by?.email ? ` <${r.by.email}>` : ''} ·{' '}
                  {adminDate(r.created_at)}
                </p>
                {r.message && (
                  <p className='text-sm break-words whitespace-pre-line'>
                    {r.message}
                  </p>
                )}
              </div>
              {r.status === 'open' ? (
                <div className='flex gap-2'>
                  <Button size='sm' onClick={() => void answer(r.id, 'done')}>
                    {t('admin.billing.requests.done')}
                  </Button>
                  <Button
                    size='sm'
                    variant='outline'
                    onClick={() => void answer(r.id, 'declined')}
                  >
                    {t('admin.billing.requests.decline')}
                  </Button>
                </div>
              ) : (
                <Badge variant='outline'>
                  {r.status === 'done'
                    ? t('admin.billing.requests.doneStatus')
                    : t('admin.billing.requests.declined')}
                </Badge>
              )}
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

function BillingSettings() {
  const { t } = useTranslation()
  const settings = useQuery({
    queryKey: ['platform', 'billing-settings'],
    queryFn: () =>
      get<{ company: Company; regions: Record<string, 'A' | 'B'> }>(
        '/platform/billing/settings'
      ),
  })

  if (!settings.data) return <p role='status'>{t('app.loading')}</p>

  return (
    <div className='grid grid-cols-1 gap-4 lg:grid-cols-2'>
      <CompanyForm
        key={JSON.stringify(settings.data.company)}
        company={settings.data.company}
      />
      <Regions regions={settings.data.regions} />
    </div>
  )
}

const TEXT_FIELDS = [
  ['name', 'companyName', 120],
  ['address', 'address', 300],
  ['email', 'email', 190],
  ['phone', 'phone', 40],
  ['tax_id', 'taxId', 60],
  ['tax_name', 'taxName', 30],
] as const

function CompanyForm({ company }: { company: Company }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [values, setValues] = useState(() => ({ ...company }))
  const [rate, setRate] = useState(rateToText(company.tax_rate))
  const [saving, setSaving] = useState(false)
  const rateValue = textToRate(rate)
  const rateOk = rateValue !== null && rateValue <= 5000

  async function save() {
    if (!rateOk) return
    setSaving(true)
    try {
      await put('/platform/billing/settings', {
        name: values.name.trim(),
        address: values.address.trim(),
        email: values.email.trim(),
        phone: values.phone.trim(),
        tax_id: values.tax_id.trim(),
        tax_name: values.tax_name.trim(),
        tax_rate: rateValue,
      })
      toast.success(t('app.saved'))
      await client.invalidateQueries({
        queryKey: ['platform', 'billing-settings'],
      })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Card className='min-w-0'>
      <CardHeader>
        <CardTitle>{t('admin.billing.company')}</CardTitle>
      </CardHeader>
      <CardContent className='space-y-4'>
        {TEXT_FIELDS.map(([field, label, max]) => (
          <div key={field} className='space-y-2'>
            <Label htmlFor={`co-${field}`}>{t(`admin.billing.${label}`)}</Label>
            <Input
              id={`co-${field}`}
              value={values[field]}
              maxLength={max}
              onChange={(e) =>
                setValues({ ...values, [field]: e.target.value })
              }
            />
          </div>
        ))}
        <div className='space-y-2'>
          <Label htmlFor='co-rate'>{t('admin.billing.taxRate')}</Label>
          <Input
            id='co-rate'
            inputMode='decimal'
            className='w-32'
            value={rate}
            aria-invalid={!rateOk}
            onChange={(e) => setRate(e.target.value)}
          />
          {!rateOk && (
            <p className='text-sm text-destructive'>
              {t('admin.billing.badRate')}
            </p>
          )}
        </div>
        <Button
          onClick={() => void save()}
          disabled={saving || !rateOk || values.name.trim().length < 2}
        >
          {t('app.save')}
        </Button>
      </CardContent>
    </Card>
  )
}

function Regions({ regions }: { regions: Record<string, 'A' | 'B'> }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [country, setCountry] = useState('')
  const [region, setRegion] = useState<'A' | 'B' | 'C'>('C')
  const [saving, setSaving] = useState(false)
  const code = country.trim().toUpperCase()

  async function save() {
    setSaving(true)
    try {
      await put('/platform/billing/regions', { country: code, region })
      toast.success(t('app.saved'))
      setCountry('')
      await client.invalidateQueries({
        queryKey: ['platform', 'billing-settings'],
      })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setSaving(false)
    }
  }

  const byRegion = (r: 'A' | 'B') =>
    Object.entries(regions)
      .filter(([, value]) => value === r)
      .map(([c]) => c)

  return (
    <Card className='min-w-0'>
      <CardHeader>
        <CardTitle>{t('admin.billing.regions')}</CardTitle>
        <p className='text-sm text-muted-foreground'>
          {t('admin.billing.regionsDesc')}
        </p>
      </CardHeader>
      <CardContent className='space-y-4'>
        {(['A', 'B'] as const).map((r) => (
          <div key={r}>
            <p className='text-sm font-medium'>
              {t(`admin.billing.regionName.${r}`)}
            </p>
            <p className='text-sm break-words text-muted-foreground'>
              {byRegion(r).join(', ')}
            </p>
          </div>
        ))}
        <div className='flex flex-wrap items-end gap-2'>
          <div className='space-y-2'>
            <Label htmlFor='region-country'>{t('admin.billing.country')}</Label>
            <Input
              id='region-country'
              className='w-24 uppercase'
              maxLength={2}
              value={country}
              onChange={(e) => setCountry(e.target.value)}
            />
          </div>
          <div className='space-y-2'>
            <Label htmlFor='region-region'>{t('admin.billing.region')}</Label>
            <Select
              value={region}
              onValueChange={(v) => setRegion(v as 'A' | 'B' | 'C')}
            >
              <SelectTrigger id='region-region' className='w-48'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {(['A', 'B', 'C'] as const).map((r) => (
                  <SelectItem key={r} value={r}>
                    {t(`admin.billing.regionName.${r}`)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <Button
            onClick={() => void save()}
            disabled={saving || !/^[A-Z]{2}$/.test(code)}
          >
            {t('admin.billing.move')}
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}
