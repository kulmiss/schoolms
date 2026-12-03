import { useState } from 'react'
import {
  keepPreviousData,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'
import { Download, Paperclip } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { formatMoney, parseMoney } from '@/lib/money'
import { useCan, useSchoolFormat } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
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
import { ConfirmDialog } from '@/components/confirm-dialog'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { SchoolDateField } from '@/components/school-date-field'
import {
  type Category,
  type Entry,
  type EntryList,
  financeApi,
  type Kind,
  type Method,
} from './api'

const ALL = 'all'
const METHODS: Method[] = ['cash', 'bank', 'mobile']

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** Expenses and other income (D114–D117), categories, and income vs expenses. */
export function FinancePage() {
  const { t } = useTranslation()
  const { currency } = useSchoolFormat()

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('finance.title')}
          description={t('finance.description')}
        />
        <Tabs defaultValue='entries' className='gap-4'>
          <TabsList className='max-w-full justify-start overflow-x-auto'>
            <TabsTrigger value='entries'>
              {t('finance.tabs.entries')}
            </TabsTrigger>
            <TabsTrigger value='report'>{t('finance.tabs.report')}</TabsTrigger>
          </TabsList>
          <TabsContent value='entries'>
            <EntriesTab currency={currency} />
          </TabsContent>
          <TabsContent value='report'>
            <ReportTab currency={currency} />
          </TabsContent>
        </Tabs>
      </Main>
    </>
  )
}

function EntriesTab({ currency }: { currency: string }) {
  const { t, i18n } = useTranslation()
  const can = useCan()
  const dates = useDates()
  const client = useQueryClient()
  const [kind, setKind] = useState<Kind | typeof ALL>(ALL)
  const [page, setPage] = useState(1)
  const [adding, setAdding] = useState<Kind | null>(null)
  const [voiding, setVoiding] = useState<Entry | null>(null)
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)
  const [managing, setManaging] = useState(false)
  const list = useQuery({
    queryKey: ['finance', 'entries', kind, page],
    queryFn: () =>
      financeApi.entries({ kind: kind === ALL ? undefined : kind, page }),
    placeholderData: keepPreviousData,
  })
  const data = list.data
  const money = (a: string) => formatMoney(a, currency, i18n.language)
  const pages = data ? Math.max(1, Math.ceil(data.count / data.per_page)) : 1
  const refresh = () => void client.invalidateQueries({ queryKey: ['finance'] })

  async function doVoid() {
    if (!voiding) return
    setBusy(true)
    try {
      await financeApi.void(voiding.id, reason.trim())
      toast.success(t('finance.voided'))
      setVoiding(null)
      setReason('')
      refresh()
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className='grid gap-4'>
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='finance-kind'>{t('finance.show')}</Label>
          <Select
            value={kind}
            onValueChange={(v) => {
              setKind(v as Kind | typeof ALL)
              setPage(1)
            }}
          >
            <SelectTrigger id='finance-kind' className='w-44'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>{t('finance.kinds.all')}</SelectItem>
              <SelectItem value='expense'>
                {t('finance.kinds.expense')}
              </SelectItem>
              <SelectItem value='income'>
                {t('finance.kinds.income')}
              </SelectItem>
            </SelectContent>
          </Select>
        </div>
        {can('finance.record') && (
          <div className='ms-auto flex flex-wrap gap-2'>
            <Button onClick={() => setAdding('expense')}>
              {t('finance.addExpense')}
            </Button>
            <Button variant='outline' onClick={() => setAdding('income')}>
              {t('finance.addIncome')}
            </Button>
            <Button variant='ghost' onClick={() => setManaging(true)}>
              {t('finance.categories.manage')}
            </Button>
          </div>
        )}
      </div>
      {data && (
        <p className='text-sm'>
          {t('finance.summary', {
            income: money(data.totals.income),
            expense: money(data.totals.expense),
          })}
        </p>
      )}
      {data && data.count === 0 && (
        <p className='text-muted-foreground'>{t('finance.none')}</p>
      )}
      {data && data.data.length > 0 && (
        <ul className='grid gap-2'>
          {data.data.map((e) => (
            <li
              key={e.id}
              className={`flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border px-3 py-2 text-sm ${e.voided ? 'text-muted-foreground' : ''}`}
            >
              <span>{dates.day(e.happened_on)}</span>
              <Badge variant={e.kind === 'income' ? 'secondary' : 'outline'}>
                {t(`finance.kinds.${e.kind}`)}
              </Badge>
              <span className='font-medium'>{e.category.name}</span>
              <span
                className={`tabular-nums ${e.voided ? 'line-through' : ''}`}
              >
                {money(e.amount)}
              </span>
              <span>
                {t(`finance.methods.${e.method}`)}
                {e.reference ? ` · ${e.reference}` : ''}
              </span>
              {e.party && <span>{e.party}</span>}
              {e.note && (
                <span className='text-muted-foreground'>{e.note}</span>
              )}
              {e.voided && (
                <Badge variant='destructive' title={e.voided.reason ?? ''}>
                  {t('finance.void')}
                </Badge>
              )}
              <span className='ms-auto flex gap-1'>
                {e.has_bill && (
                  <Button
                    size='sm'
                    variant='ghost'
                    aria-label={t('finance.openBill', {
                      name: e.category.name,
                    })}
                    onClick={() =>
                      void financeApi
                        .bill(e.id, `bill-${e.happened_on}`)
                        .catch((x: unknown) => failed(x, t('app.error')))
                    }
                  >
                    <Paperclip />
                  </Button>
                )}
                {!e.voided && can('finance.void') && (
                  <Button
                    size='sm'
                    variant='outline'
                    aria-label={t('finance.voidFor', {
                      name: e.category.name,
                      amount: money(e.amount),
                    })}
                    onClick={() => setVoiding(e)}
                  >
                    {t('finance.voidButton')}
                  </Button>
                )}
              </span>
            </li>
          ))}
        </ul>
      )}
      {pages > 1 && (
        <div className='flex items-center justify-end gap-2'>
          <Button
            variant='outline'
            size='sm'
            disabled={page <= 1}
            onClick={() => setPage((p) => p - 1)}
          >
            {t('fees.debtors.previous')}
          </Button>
          <span className='text-sm' aria-live='polite'>
            {t('fees.debtors.page', { page, pages })}
          </span>
          <Button
            variant='outline'
            size='sm'
            disabled={page >= pages}
            onClick={() => setPage((p) => p + 1)}
          >
            {t('fees.debtors.next')}
          </Button>
        </div>
      )}
      {adding && data && (
        <AddEntry
          kind={adding}
          list={data}
          onClose={() => setAdding(null)}
          onSaved={refresh}
        />
      )}
      {managing && data && (
        <Categories
          categories={data.categories}
          onClose={() => setManaging(false)}
          onChanged={refresh}
        />
      )}
      <ConfirmDialog
        open={voiding !== null}
        onOpenChange={(o) => {
          if (!o) {
            setVoiding(null)
            setReason('')
          }
        }}
        title={t('finance.voidTitle')}
        desc={t('finance.voidHelp')}
        confirmText={t('finance.voidButton')}
        destructive
        isLoading={busy}
        disabled={reason.trim() === ''}
        handleConfirm={() => void doVoid()}
      >
        <div className='grid gap-1'>
          <Label htmlFor='void-reason'>{t('finance.reason')}</Label>
          <Input
            id='void-reason'
            value={reason}
            maxLength={255}
            onChange={(e) => setReason(e.target.value)}
          />
        </div>
      </ConfirmDialog>
    </div>
  )
}

function AddEntry({
  kind,
  list,
  onClose,
  onSaved,
}: {
  kind: Kind
  list: EntryList
  onClose: () => void
  onSaved: () => void
}) {
  const { t } = useTranslation()
  const choices = list.categories.filter((c) => c.kind === kind)
  const [category, setCategory] = useState(choices[0]?.id ?? '')
  const [amount, setAmount] = useState('')
  const [day, setDay] = useState(list.today)
  const [method, setMethod] = useState<Method>('cash')
  const [reference, setReference] = useState('')
  const [party, setParty] = useState('')
  const [note, setNote] = useState('')
  const [bill, setBill] = useState<File | null>(null)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function save() {
    const value = parseMoney(amount, list.currency)
    const problems: Record<string, string> = {}
    if (value === null || value === parseMoney('0', list.currency))
      problems.amount = t('finance.needAmount')
    if (category === '') problems.category = t('finance.needCategory')
    if (method !== 'cash' && reference.trim() === '')
      problems.reference = t('finance.needReference')
    setErrors(problems)
    if (Object.keys(problems).length > 0) return
    const form = new FormData()
    form.set('kind', kind)
    form.set('category', category)
    form.set('amount', value!)
    form.set('happened_on', day)
    form.set('method', method)
    if (method !== 'cash') form.set('reference', reference.trim())
    if (party.trim() !== '') form.set('party', party.trim())
    if (note.trim() !== '') form.set('note', note.trim())
    if (bill) form.set('bill', bill)
    setBusy(true)
    try {
      await financeApi.record(form)
      toast.success(t('finance.saved'))
      onSaved()
      onClose()
    } catch (e) {
      if (e instanceof ApiError && Object.keys(e.errors).length > 0)
        setErrors(
          Object.fromEntries(
            Object.entries(e.errors).map(([k, m]) => [k, m[0] ?? ''])
          )
        )
      else failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>
            {kind === 'expense'
              ? t('finance.addExpense')
              : t('finance.addIncome')}
          </DialogTitle>
        </DialogHeader>
        <form
          id='entry-form'
          className='grid gap-3'
          onSubmit={(e) => {
            e.preventDefault()
            void save()
          }}
        >
          <div className='grid gap-1'>
            <Label htmlFor='entry-category'>{t('finance.category')}</Label>
            <Select value={category} onValueChange={setCategory}>
              <SelectTrigger id='entry-category' className='w-60'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {choices.map((c) => (
                  <SelectItem key={c.id} value={c.id}>
                    {c.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <Problem text={errors.category} />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='entry-amount'>{t('finance.amount')}</Label>
            <Input
              id='entry-amount'
              className='w-40'
              inputMode='decimal'
              autoFocus
              maxLength={20}
              value={amount}
              onChange={(e) => setAmount(e.target.value)}
            />
            <Problem text={errors.amount} />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='entry-day'>{t('finance.day')}</Label>
            <SchoolDateField id='entry-day' value={day} onChange={setDay} />
            <Problem text={errors.happened_on} />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='entry-method'>{t('finance.method')}</Label>
            <Select
              value={method}
              onValueChange={(v) => setMethod(v as Method)}
            >
              <SelectTrigger id='entry-method' className='w-40'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {METHODS.map((m) => (
                  <SelectItem key={m} value={m}>
                    {t(`finance.methods.${m}`)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          {method !== 'cash' && (
            <div className='grid gap-1'>
              <Label htmlFor='entry-reference'>{t('finance.reference')}</Label>
              <Input
                id='entry-reference'
                maxLength={60}
                value={reference}
                onChange={(e) => setReference(e.target.value)}
              />
              <Problem text={errors.reference} />
            </div>
          )}
          <div className='grid gap-1'>
            <Label htmlFor='entry-party'>
              {kind === 'expense' ? t('finance.paidTo') : t('finance.from')}
            </Label>
            <Input
              id='entry-party'
              maxLength={120}
              value={party}
              onChange={(e) => setParty(e.target.value)}
            />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='entry-note'>{t('finance.note')}</Label>
            <Input
              id='entry-note'
              maxLength={255}
              value={note}
              onChange={(e) => setNote(e.target.value)}
            />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='entry-bill'>{t('finance.bill')}</Label>
            <Input
              id='entry-bill'
              type='file'
              accept='application/pdf,image/jpeg,image/png,image/webp'
              onChange={(e) => setBill(e.target.files?.[0] ?? null)}
            />
            <p className='text-xs text-muted-foreground'>
              {t('finance.billHelp')}
            </p>
            <Problem text={errors.bill} />
          </div>
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button type='submit' form='entry-form' disabled={busy}>
            {t('finance.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function Categories({
  categories,
  onClose,
  onChanged,
}: {
  categories: Category[]
  onClose: () => void
  onChanged: () => void
}) {
  const { t } = useTranslation()
  const [kind, setKind] = useState<Kind>('expense')
  const [name, setName] = useState('')
  const [renaming, setRenaming] = useState<string | null>(null)
  const [newName, setNewName] = useState('')
  const [error, setError] = useState<string | undefined>()
  const [busy, setBusy] = useState(false)

  async function run(action: () => Promise<unknown>) {
    setBusy(true)
    try {
      await action()
      setError(undefined)
      onChanged()
      return true
    } catch (e) {
      if (e instanceof ApiError && e.errors.name?.[0])
        setError(e.errors.name[0])
      else failed(e, t('app.error'))
      return false
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t('finance.categories.title')}</DialogTitle>
        </DialogHeader>
        <form
          className='flex flex-wrap items-end gap-2'
          onSubmit={(e) => {
            e.preventDefault()
            if (name.trim() === '') {
              setError(t('finance.categories.needName'))
              return
            }
            void run(() => financeApi.addCategory(kind, name.trim())).then(
              (ok) => ok && setName('')
            )
          }}
        >
          <div className='grid gap-1'>
            <Label htmlFor='category-kind'>
              {t('finance.categories.kind')}
            </Label>
            <Select value={kind} onValueChange={(v) => setKind(v as Kind)}>
              <SelectTrigger id='category-kind' className='w-36'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='expense'>
                  {t('finance.kinds.expense')}
                </SelectItem>
                <SelectItem value='income'>
                  {t('finance.kinds.income')}
                </SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='category-name'>
              {t('finance.categories.name')}
            </Label>
            <Input
              id='category-name'
              maxLength={60}
              value={name}
              onChange={(e) => setName(e.target.value)}
            />
          </div>
          <Button type='submit' disabled={busy}>
            {t('finance.categories.add')}
          </Button>
        </form>
        <Problem text={error} />
        <ul className='grid max-h-80 gap-1 overflow-y-auto text-sm'>
          {categories.map((c) => (
            <li key={c.id} className='flex items-center gap-2'>
              <Badge variant='outline'>{t(`finance.kinds.${c.kind}`)}</Badge>
              {renaming === c.id ? (
                <form
                  className='flex gap-1'
                  onSubmit={(e) => {
                    e.preventDefault()
                    if (newName.trim() === '') {
                      setError(t('finance.categories.needName'))
                      return
                    }
                    void run(() =>
                      financeApi.renameCategory(c.id, newName.trim())
                    ).then((ok) => ok && setRenaming(null))
                  }}
                >
                  <Input
                    aria-label={t('finance.categories.newName', {
                      name: c.name,
                    })}
                    className='h-8 w-44'
                    maxLength={60}
                    autoFocus
                    value={newName}
                    onChange={(e) => setNewName(e.target.value)}
                  />
                  <Button size='sm' type='submit' disabled={busy}>
                    {t('finance.categories.saveName')}
                  </Button>
                </form>
              ) : (
                <>
                  <span>{c.name}</span>
                  <Button
                    size='sm'
                    variant='ghost'
                    aria-label={t('finance.categories.rename', {
                      name: c.name,
                    })}
                    onClick={() => {
                      setRenaming(c.id)
                      setNewName(c.name)
                    }}
                  >
                    {t('finance.categories.renameShort')}
                  </Button>
                </>
              )}
              <Button
                size='sm'
                variant='ghost'
                className='ms-auto'
                disabled={busy}
                aria-label={t('finance.categories.delete', { name: c.name })}
                onClick={() => void run(() => financeApi.deleteCategory(c.id))}
              >
                {t('finance.categories.deleteShort')}
              </Button>
            </li>
          ))}
        </ul>
        <p className='text-xs text-muted-foreground'>
          {t('finance.categories.deleteHelp')}
        </p>
      </DialogContent>
    </Dialog>
  )
}

function ReportTab({ currency }: { currency: string }) {
  const { t, i18n } = useTranslation()
  const [range, setRange] = useState<{ from: string; to: string } | null>(null)
  const report = useQuery({
    queryKey: ['finance', 'report', range?.from ?? '', range?.to ?? ''],
    queryFn: () => financeApi.report(range?.from, range?.to),
    placeholderData: keepPreviousData,
  })
  const data = report.data
  const money = (a: string) => formatMoney(a, currency, i18n.language)
  const month = (ym: string) =>
    new Intl.DateTimeFormat(i18n.language, {
      month: 'short',
      year: '2-digit',
      timeZone: 'UTC',
    }).format(new Date(`${ym}-01T00:00:00Z`))
  type Row = {
    key: string
    label: string
    months: string[]
    total: string
    strong?: boolean
  }
  const rows: Row[] = data
    ? [
        ...data.sources.map((s) => ({
          key: s.key,
          label: t(s.label),
          months: s.months,
          total: s.total,
        })),
        ...data.income.map((l) => ({
          key: `i-${l.name}`,
          label: l.name,
          months: l.months,
          total: l.total,
        })),
        {
          key: 'income',
          label: t('finance.report.allIncome'),
          months: data.totals.income,
          total: data.totals.income_total,
          strong: true,
        },
        ...data.expenses.map((l) => ({
          key: `e-${l.name}`,
          label: l.name,
          months: l.months,
          total: l.total,
        })),
        {
          key: 'expenses',
          label: t('finance.report.allExpenses'),
          months: data.totals.expenses,
          total: data.totals.expenses_total,
          strong: true,
        },
        {
          key: 'net',
          label: t('finance.report.leftOver'),
          months: data.totals.net,
          total: data.totals.net_total,
          strong: true,
        },
      ]
    : []

  return (
    <div className='grid gap-4'>
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='report-from'>{t('finance.report.from')}</Label>
          <SchoolDateField
            id='report-from'
            value={range?.from ?? data?.from ?? ''}
            onChange={(v) =>
              setRange({ from: v, to: range?.to ?? data?.to ?? v })
            }
          />
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='report-to'>{t('finance.report.to')}</Label>
          <SchoolDateField
            id='report-to'
            value={range?.to ?? data?.to ?? ''}
            onChange={(v) =>
              setRange({ from: range?.from ?? data?.from ?? v, to: v })
            }
          />
        </div>
        <Button
          variant='outline'
          className='ms-auto'
          disabled={!data}
          onClick={() =>
            data &&
            void financeApi
              .reportCsv(data.from, data.to)
              .catch((e: unknown) => failed(e, t('app.error')))
          }
        >
          <Download />
          {t('finance.report.csv')}
        </Button>
      </div>
      {report.error instanceof ApiError && (
        <p className='text-sm text-destructive' role='alert'>
          {report.error.message}
        </p>
      )}
      {data && (
        <>
          <p className='text-sm'>
            {t('finance.report.summary', {
              income: money(data.totals.income_total),
              expenses: money(data.totals.expenses_total),
              net: money(data.totals.net_total),
            })}
          </p>
          <div className='overflow-x-auto rounded-md border'>
            <table className='w-full border-collapse text-sm'>
              <caption className='sr-only'>{t('finance.tabs.report')}</caption>
              <thead>
                <tr className='border-b'>
                  <th
                    scope='col'
                    className='sticky left-0 bg-background p-2 text-left'
                  >
                    {t('finance.report.line')}
                  </th>
                  {data.months.map((m) => (
                    <th
                      key={m}
                      scope='col'
                      className='p-2 text-right whitespace-nowrap'
                    >
                      {month(m)}
                    </th>
                  ))}
                  <th scope='col' className='p-2 text-right'>
                    {t('finance.report.total')}
                  </th>
                </tr>
              </thead>
              <tbody>
                {rows.map((r) => (
                  <tr
                    key={r.key}
                    className={`border-b last:border-0 ${r.strong ? 'font-semibold' : ''}`}
                  >
                    <th
                      scope='row'
                      className='sticky left-0 bg-background p-2 text-left font-normal'
                    >
                      <span className={r.strong ? 'font-semibold' : ''}>
                        {r.label}
                      </span>
                    </th>
                    {r.months.map((v, i) => (
                      <td
                        key={data.months[i]}
                        className='p-2 text-right whitespace-nowrap tabular-nums'
                      >
                        {money(v)}
                      </td>
                    ))}
                    <td className='p-2 text-right whitespace-nowrap tabular-nums'>
                      {money(r.total)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}
    </div>
  )
}

function Problem({ text }: { text?: string }) {
  if (!text) return null
  return (
    <p className='text-sm text-destructive' role='alert'>
      {text}
    </p>
  )
}
