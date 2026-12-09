import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, FileText, Pencil, Plus, RefreshCw } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { formatMoney } from '@/lib/money'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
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
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import {
  type ItemKind,
  type ItemMethod,
  openPdf,
  type PayItem,
  payrollApi,
  type StaffRow,
} from './api'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** Payroll, owner only (D153): months, staff pay, allowances and deductions. */
export function PayrollPage() {
  const { t } = useTranslation()
  const [run, setRun] = useState<string | null>(null)

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('payroll.title')}
          description={t('payroll.description')}
        />
        <Tabs defaultValue='months' className='gap-4'>
          <TabsList className='max-w-full justify-start overflow-x-auto'>
            <TabsTrigger value='months'>{t('payroll.tabs.months')}</TabsTrigger>
            <TabsTrigger value='staff'>{t('payroll.tabs.staff')}</TabsTrigger>
            <TabsTrigger value='items'>{t('payroll.tabs.items')}</TabsTrigger>
          </TabsList>
          <TabsContent value='months'>
            {run ? (
              <RunView id={run} onBack={() => setRun(null)} />
            ) : (
              <Months onOpen={setRun} />
            )}
          </TabsContent>
          <TabsContent value='staff'>
            <StaffTab />
          </TabsContent>
          <TabsContent value='items'>
            <ItemsTab />
          </TabsContent>
        </Tabs>
      </Main>
    </>
  )
}

function useMoney() {
  const { i18n } = useTranslation()
  return (amount: string, currency: string) =>
    amount.startsWith('-')
      ? `−${formatMoney(amount.slice(1), currency, i18n.language)}`
      : formatMoney(amount, currency, i18n.language)
}

function Months({ onOpen }: { onOpen: (id: string) => void }) {
  const { t } = useTranslation()
  const money = useMoney()
  const [making, setMaking] = useState(false)
  const data = useQuery({
    queryKey: ['payroll', 'runs'],
    queryFn: payrollApi.runs,
  }).data

  if (!data) return null

  return (
    <div className='grid gap-3'>
      <Button className='w-fit' onClick={() => setMaking(true)}>
        <Plus aria-hidden /> {t('payroll.newMonth')}
      </Button>
      {data.data.length === 0 && (
        <p className='text-muted-foreground'>{t('payroll.none')}</p>
      )}
      <ul className='grid gap-3' aria-label={t('payroll.tabs.months')}>
        {data.data.map((r) => (
          <li key={r.id} className='grid min-w-0 gap-1 rounded-lg border p-3'>
            <div className='flex flex-wrap items-start justify-between gap-2'>
              <p className='font-medium'>{r.name}</p>
              <Badge
                variant={r.status === 'approved' ? 'default' : 'secondary'}
              >
                {t(`payroll.${r.status}`)}
              </Badge>
            </div>
            <p className='text-sm [overflow-wrap:anywhere] text-muted-foreground'>
              {t('payroll.people', { count: r.people })} ·{' '}
              {t('payroll.totals', {
                gross: money(r.gross, data.currency),
                deductions: money(r.deductions, data.currency),
                net: money(r.net, data.currency),
              })}
            </p>
            <Button
              size='sm'
              variant='outline'
              className='w-fit'
              onClick={() => onOpen(r.id)}
            >
              {t('payroll.open')}
            </Button>
          </li>
        ))}
      </ul>
      {making && (
        <MonthDialog
          calendar={data.calendar}
          thisMonth={data.this_month}
          onClose={(id) => {
            setMaking(false)
            if (id) onOpen(id)
          }}
        />
      )}
    </div>
  )
}

function MonthDialog({
  calendar,
  thisMonth,
  onClose,
}: {
  calendar: 'gregorian' | 'ethiopian'
  thisMonth: { year: number; month: number }
  onClose: (id: string | null) => void
}) {
  const { t, i18n } = useTranslation()
  const client = useQueryClient()
  const [year, setYear] = useState(String(thisMonth.year))
  const [month, setMonth] = useState(String(thisMonth.month))
  const [error, setError] = useState<string | null>(null)
  const names =
    calendar === 'ethiopian'
      ? (t('ethiopian.months', { returnObjects: true }) as string[]).slice(
          0,
          12
        )
      : Array.from({ length: 12 }, (_, i) =>
          new Intl.DateTimeFormat(i18n.language, {
            month: 'long',
            timeZone: 'UTC',
          }).format(new Date(Date.UTC(2026, i, 15)))
        )

  const make = async () => {
    setError(null)
    try {
      const made = await payrollApi.open(Number(year), Number(month))
      void client.invalidateQueries({ queryKey: ['payroll', 'runs'] })
      onClose(made.id)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose(null)}>
      <DialogContent className='sm:max-w-md'>
        <DialogHeader>
          <DialogTitle>{t('payroll.month.title')}</DialogTitle>
        </DialogHeader>
        <div className='grid grid-cols-1 gap-4 sm:grid-cols-2'>
          <div className='grid gap-2'>
            <Label htmlFor='payroll-month'>{t('payroll.month.month')}</Label>
            <Select value={month} onValueChange={setMonth}>
              <SelectTrigger id='payroll-month' className='w-full'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {names.map((n, i) => (
                  <SelectItem key={n} value={String(i + 1)}>
                    {n}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='payroll-year'>{t('payroll.month.year')}</Label>
            <Input
              id='payroll-year'
              inputMode='numeric'
              maxLength={4}
              value={year}
              onChange={(e) => setYear(e.target.value.replace(/\D/g, ''))}
            />
          </div>
        </div>
        {error && (
          <p role='alert' className='text-sm text-destructive'>
            {error}
          </p>
        )}
        <DialogFooter>
          <Button variant='outline' onClick={() => onClose(null)}>
            {t('payroll.month.cancel')}
          </Button>
          <Button onClick={() => void make()} disabled={year.length !== 4}>
            {t('payroll.month.make')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function RunView({ id, onBack }: { id: string; onBack: () => void }) {
  const { t } = useTranslation()
  const dates = useDates()
  const money = useMoney()
  const client = useQueryClient()
  const currency = useQuery({
    queryKey: ['payroll', 'runs'],
    queryFn: payrollApi.runs,
  }).data?.currency
  const run = useQuery({
    queryKey: ['payroll', 'run', id],
    queryFn: () => payrollApi.run(id),
  }).data
  const [approving, setApproving] = useState(false)
  const [removing, setRemoving] = useState(false)
  const refresh = () => client.invalidateQueries({ queryKey: ['payroll'] })

  if (!run || !currency) return null
  const draft = run.status === 'draft'

  return (
    <div className='grid gap-4'>
      <Button
        variant='link'
        className='w-fit px-0 text-muted-foreground'
        onClick={onBack}
      >
        <ArrowLeft aria-hidden /> {t('payroll.back')}
      </Button>
      <div className='flex flex-wrap items-start justify-between gap-2'>
        <div>
          <h2 className='text-xl font-semibold'>{run.name}</h2>
          <p className='text-sm text-muted-foreground'>
            {t('payroll.period', {
              from: dates.day(run.period_from),
              to: dates.day(run.period_to),
            })}{' '}
            · {t('payroll.workingDays', { count: run.working_days })}
          </p>
        </div>
        <Badge variant={draft ? 'secondary' : 'default'}>
          {t(`payroll.${run.status}`)}
        </Badge>
      </div>
      <p className='text-sm [overflow-wrap:anywhere]'>
        {t('payroll.totals', {
          gross: money(run.gross, currency),
          deductions: money(run.deductions, currency),
          net: money(run.net, currency),
        })}
      </p>
      {run.slips.length === 0 && (
        <p className='text-muted-foreground'>{t('payroll.nobody')}</p>
      )}
      {run.slips.length > 0 && (
        <div className='overflow-x-auto'>
          <Table aria-label={run.name}>
            <TableHeader>
              <TableRow>
                <TableHead>{t('payroll.table.name')}</TableHead>
                <TableHead className='text-end'>
                  {t('payroll.table.basic')}
                </TableHead>
                <TableHead>{t('payroll.table.unpaid')}</TableHead>
                <TableHead className='text-end'>
                  {t('payroll.table.gross')}
                </TableHead>
                <TableHead className='text-end'>
                  {t('payroll.table.deductions')}
                </TableHead>
                <TableHead className='text-end'>
                  {t('payroll.table.net')}
                </TableHead>
                <TableHead />
              </TableRow>
            </TableHeader>
            <TableBody>
              {run.slips.map((s) => (
                <TableRow key={s.id}>
                  <TableCell className='font-medium'>
                    {s.name}
                    {s.job_title && (
                      <span className='block text-xs font-normal text-muted-foreground'>
                        {s.job_title}
                      </span>
                    )}
                  </TableCell>
                  <TableCell className='text-end tabular-nums'>
                    {money(s.basic, currency)}
                  </TableCell>
                  <TableCell>
                    <div className='grid gap-1'>
                      {draft ? (
                        <Input
                          className='h-8 w-16'
                          inputMode='numeric'
                          aria-label={t('payroll.table.extra', {
                            name: s.name,
                          })}
                          defaultValue={String(s.extra_days)}
                          onBlur={(e) => {
                            const days = Number(
                              e.target.value.replace(/\D/g, '') || '0'
                            )
                            if (days === s.extra_days) return
                            payrollApi
                              .extraDays(s.id, days)
                              .then(() => void refresh())
                              .catch((err: unknown) =>
                                failed(err, t('app.error'))
                              )
                          }}
                        />
                      ) : (
                        <span className='tabular-nums'>
                          {s.extra_days + s.leave_days}
                        </span>
                      )}
                      {s.leave_days > 0 && (
                        <span className='text-xs text-muted-foreground'>
                          {t('payroll.table.leave', { count: s.leave_days })}
                        </span>
                      )}
                      {s.missing_checkins > 0 && (
                        <span className='text-xs text-muted-foreground'>
                          {t('payroll.table.checkins', {
                            count: s.missing_checkins,
                          })}
                        </span>
                      )}
                    </div>
                  </TableCell>
                  <TableCell className='text-end tabular-nums'>
                    {money(s.gross, currency)}
                  </TableCell>
                  <TableCell className='text-end tabular-nums'>
                    {money(s.deductions, currency)}
                  </TableCell>
                  <TableCell
                    className={
                      s.net.startsWith('-')
                        ? 'text-end font-medium text-destructive tabular-nums'
                        : 'text-end font-medium tabular-nums'
                    }
                  >
                    {money(s.net, currency)}
                  </TableCell>
                  <TableCell>
                    <Button
                      size='sm'
                      variant='ghost'
                      aria-label={`${t('payroll.payslip')} · ${s.name}`}
                      onClick={() =>
                        openPdf(payrollApi.pdfPath(s.id)).catch(
                          (err: unknown) => failed(err, t('app.error'))
                        )
                      }
                    >
                      <FileText aria-hidden />
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
      {draft ? (
        <div className='flex flex-wrap gap-2'>
          <Button
            variant='outline'
            onClick={() =>
              payrollApi
                .refresh(run.id)
                .then(() => void refresh())
                .catch((err: unknown) => failed(err, t('app.error')))
            }
          >
            <RefreshCw aria-hidden /> {t('payroll.refresh')}
          </Button>
          <Button onClick={() => setApproving(true)}>
            {t('payroll.approve')}
          </Button>
          <Button variant='outline' onClick={() => setRemoving(true)}>
            {t('payroll.remove')}
          </Button>
        </div>
      ) : (
        <p className='text-sm text-muted-foreground'>
          {t('payroll.approvedNote')}
        </p>
      )}
      <ConfirmDialog
        open={approving}
        onOpenChange={setApproving}
        title={t('payroll.approveTitle')}
        desc={t('payroll.approveDesc')}
        confirmText={t('payroll.approve')}
        handleConfirm={() => {
          setApproving(false)
          payrollApi
            .approve(run.id)
            .then(() => void refresh())
            .catch((err: unknown) => failed(err, t('app.error')))
        }}
      />
      <ConfirmDialog
        open={removing}
        onOpenChange={setRemoving}
        title={t('payroll.removeTitle')}
        desc={t('payroll.removeDesc')}
        destructive
        confirmText={t('payroll.remove')}
        handleConfirm={() => {
          setRemoving(false)
          payrollApi
            .remove(run.id)
            .then(() => {
              void refresh()
              onBack()
            })
            .catch((err: unknown) => failed(err, t('app.error')))
        }}
      />
    </div>
  )
}

function StaffTab() {
  const { t } = useTranslation()
  const money = useMoney()
  const staff = useQuery({
    queryKey: ['payroll', 'staff'],
    queryFn: payrollApi.staff,
  }).data
  const items = useQuery({
    queryKey: ['payroll', 'items'],
    queryFn: payrollApi.items,
  }).data?.data
  const [editing, setEditing] = useState<StaffRow | null>(null)

  if (!staff) return null

  return (
    <div className='grid gap-3'>
      <ul className='grid gap-2' aria-label={t('payroll.tabs.staff')}>
        {staff.data.map((p) => (
          <li
            key={p.id}
            className='flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2'
          >
            <span className='min-w-0 [overflow-wrap:anywhere]'>
              <span className='font-medium'>{p.name}</span>
              {p.job_title && (
                <span className='text-sm text-muted-foreground'>
                  {' '}
                  · {p.job_title}
                </span>
              )}
              <span className='block text-sm text-muted-foreground'>
                {p.basic === null
                  ? t('payroll.staff.notSet')
                  : p.on_payroll
                    ? money(p.basic, staff.currency)
                    : t('payroll.staff.off')}
              </span>
            </span>
            <Button size='sm' variant='outline' onClick={() => setEditing(p)}>
              <Pencil aria-hidden /> {t('payroll.staff.edit')}
            </Button>
          </li>
        ))}
      </ul>
      {editing && items && (
        <PersonDialog
          person={editing}
          items={items}
          onClose={() => setEditing(null)}
        />
      )}
    </div>
  )
}

function PersonDialog({
  person,
  items,
  onClose,
}: {
  person: StaffRow
  items: PayItem[]
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [basic, setBasic] = useState(person.basic ?? '')
  const [on, setOn] = useState(person.basic === null ? true : person.on_payroll)
  const [rows, setRows] = useState(
    Object.fromEntries(
      person.items.map((i) => [
        i.item,
        { excluded: i.excluded, value: i.value ?? '' },
      ])
    ) as Record<string, { excluded: boolean; value: string }>
  )
  const [error, setError] = useState<string | null>(null)
  const active = items.filter((i) => i.active)

  const save = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    try {
      await payrollApi.savePerson(person.id, {
        basic: basic.trim(),
        on_payroll: on,
        items: Object.entries(rows).map(([item, r]) => ({
          item,
          excluded: r.excluded,
          value: r.value.trim() === '' ? null : r.value.trim(),
        })),
      })
      toast.success(t('payroll.staff.saved'))
      void client.invalidateQueries({ queryKey: ['payroll'] })
      onClose()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-lg'>
        <DialogHeader>
          <DialogTitle>{person.name}</DialogTitle>
        </DialogHeader>
        <form
          id='person-form'
          className='grid gap-4'
          onSubmit={(e) => void save(e)}
        >
          <div className='grid gap-2'>
            <Label htmlFor='person-basic'>{t('payroll.staff.basic')}</Label>
            <Input
              id='person-basic'
              inputMode='decimal'
              value={basic}
              onChange={(e) => setBasic(e.target.value)}
            />
          </div>
          <label className='flex items-center gap-2 text-sm'>
            <Checkbox checked={on} onCheckedChange={(c) => setOn(c === true)} />
            {t('payroll.staff.onPayroll')}
          </label>
          <fieldset className='grid gap-3'>
            <legend className='mb-2 text-sm font-medium'>
              {t('payroll.staff.items')}
            </legend>
            {active.map((i) => {
              const row = rows[i.id]
              const given = row !== undefined && !row.excluded
              const applies = i.for_everyone
                ? row === undefined || !row.excluded
                : given
              return (
                <div key={i.id} className='grid gap-2 rounded-md border p-2'>
                  <label className='flex items-center gap-2 text-sm'>
                    <Checkbox
                      checked={applies}
                      onCheckedChange={(c) =>
                        setRows((all) => {
                          const next = { ...all }
                          if (i.for_everyone) {
                            if (c === true) delete next[i.id]
                            else next[i.id] = { excluded: true, value: '' }
                          } else if (c === true)
                            next[i.id] = {
                              excluded: false,
                              value: all[i.id]?.value ?? '',
                            }
                          else delete next[i.id]
                          return next
                        })
                      }
                    />
                    {i.name}
                    {i.for_everyone && (
                      <span className='text-xs text-muted-foreground'>
                        ({t('payroll.staff.forEveryone')})
                      </span>
                    )}
                  </label>
                  {applies && !i.for_everyone && (
                    <Input
                      aria-label={`${t('payroll.staff.ownValue')} · ${i.name}`}
                      placeholder={i.value}
                      value={row?.value ?? ''}
                      onChange={(e) =>
                        setRows((all) => ({
                          ...all,
                          [i.id]: { excluded: false, value: e.target.value },
                        }))
                      }
                    />
                  )}
                </div>
              )
            })}
          </fieldset>
          {error && (
            <p role='alert' className='text-sm text-destructive'>
              {error}
            </p>
          )}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('payroll.staff.cancel')}
          </Button>
          <Button type='submit' form='person-form'>
            {t('payroll.staff.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function ItemsTab() {
  const { t } = useTranslation()
  const money = useMoney()
  const data = useQuery({
    queryKey: ['payroll', 'items'],
    queryFn: payrollApi.items,
  }).data
  const [editing, setEditing] = useState<PayItem | 'new' | null>(null)

  if (!data) return null

  return (
    <div className='grid max-w-2xl gap-3'>
      <p className='text-sm text-muted-foreground'>{t('payroll.items.help')}</p>
      <ul className='grid gap-2' aria-label={t('payroll.tabs.items')}>
        {data.data.map((i) => (
          <li
            key={i.id}
            className='flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2'
          >
            <span className='min-w-0 [overflow-wrap:anywhere]'>
              <span className='font-medium'>{i.name}</span>{' '}
              <span className='text-sm text-muted-foreground'>
                · {t(`payroll.items.${i.kind}`)} ·{' '}
                {i.method === 'fixed'
                  ? money(i.value, data.currency)
                  : `${t('payroll.items.pct', { value: i.value })} ${t(`payroll.items.${i.method}`)}`}
                {i.cap &&
                  ` · ${t('payroll.items.capped', { cap: money(i.cap, data.currency) })}`}{' '}
                ·{' '}
                {i.for_everyone
                  ? t('payroll.items.forEveryone')
                  : t('payroll.items.onlyGiven')}
              </span>
              {!i.active && (
                <Badge variant='secondary' className='ms-2'>
                  {t('payroll.items.hidden')}
                </Badge>
              )}
            </span>
            <Button size='sm' variant='outline' onClick={() => setEditing(i)}>
              <Pencil aria-hidden /> {t('payroll.items.edit')}
            </Button>
          </li>
        ))}
      </ul>
      <Button
        variant='outline'
        className='w-fit'
        onClick={() => setEditing('new')}
      >
        <Plus aria-hidden /> {t('payroll.items.add')}
      </Button>
      {editing && (
        <ItemDialog
          item={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
        />
      )}
    </div>
  )
}

function ItemDialog({
  item,
  onClose,
}: {
  item: PayItem | null
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [name, setName] = useState(item?.name ?? '')
  const [kind, setKind] = useState<ItemKind>(item?.kind ?? 'allowance')
  const [method, setMethod] = useState<ItemMethod>(item?.method ?? 'fixed')
  const [value, setValue] = useState(item?.value ?? '')
  const [cap, setCap] = useState(item?.cap ?? '')
  const [everyone, setEveryone] = useState(item?.for_everyone ?? true)
  const [active, setActive] = useState(item?.active ?? true)
  const [error, setError] = useState<string | null>(null)
  const methods: ItemMethod[] =
    kind === 'allowance' ? ['fixed', 'basic'] : ['fixed', 'basic', 'gross']
  const chosen = methods.includes(method) ? method : 'fixed'

  const save = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    const body = {
      name: name.trim(),
      kind,
      method: chosen,
      value: value.trim(),
      cap: chosen === 'fixed' || cap.trim() === '' ? null : cap.trim(),
      for_everyone: everyone,
    }
    try {
      if (item) await payrollApi.saveItem(item.id, { ...body, active })
      else await payrollApi.addItem(body)
      void client.invalidateQueries({ queryKey: ['payroll'] })
      onClose()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-md'>
        <DialogHeader>
          <DialogTitle>{item ? item.name : t('payroll.items.add')}</DialogTitle>
        </DialogHeader>
        <form
          id='item-form'
          className='grid gap-4'
          onSubmit={(e) => void save(e)}
        >
          <div className='grid gap-2'>
            <Label htmlFor='item-name'>{t('payroll.items.name')}</Label>
            <Input
              id='item-name'
              value={name}
              maxLength={60}
              onChange={(e) => setName(e.target.value)}
            />
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='item-kind'>{t('payroll.items.kind')}</Label>
            <Select value={kind} onValueChange={(k) => setKind(k as ItemKind)}>
              <SelectTrigger id='item-kind' className='w-full'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='allowance'>
                  {t('payroll.items.allowance')}
                </SelectItem>
                <SelectItem value='deduction'>
                  {t('payroll.items.deduction')}
                </SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='item-method'>{t('payroll.items.method')}</Label>
            <Select
              value={chosen}
              onValueChange={(m) => setMethod(m as ItemMethod)}
            >
              <SelectTrigger id='item-method' className='w-full'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {methods.map((m) => (
                  <SelectItem key={m} value={m}>
                    {t(`payroll.items.${m}`)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='item-value'>{t('payroll.items.value')}</Label>
            <Input
              id='item-value'
              inputMode='decimal'
              value={value}
              onChange={(e) => setValue(e.target.value)}
            />
          </div>
          {chosen !== 'fixed' && (
            <div className='grid gap-2'>
              <Label htmlFor='item-cap'>{t('payroll.items.cap')}</Label>
              <Input
                id='item-cap'
                inputMode='decimal'
                value={cap}
                onChange={(e) => setCap(e.target.value)}
              />
            </div>
          )}
          <label className='flex items-center gap-2 text-sm'>
            <Checkbox
              checked={everyone}
              onCheckedChange={(c) => setEveryone(c === true)}
            />
            {t('payroll.items.forEveryone')}
          </label>
          {item && (
            <label className='flex items-center gap-2 text-sm'>
              <Checkbox
                checked={active}
                onCheckedChange={(c) => setActive(c === true)}
              />
              {t('payroll.items.active')}
            </label>
          )}
          {error && (
            <p role='alert' className='text-sm text-destructive'>
              {error}
            </p>
          )}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('payroll.items.cancel')}
          </Button>
          <Button
            type='submit'
            form='item-form'
            disabled={name.trim() === '' || value.trim() === ''}
          >
            {t('payroll.items.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
