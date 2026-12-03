import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { formatMoney, parseMoney } from '@/lib/money'
import { moduleOn, useCan, useMe } from '@/lib/session'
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
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { SchoolDateField } from '@/components/school-date-field'
import { type Account, type Charge, feesApi } from './api'
import { CreditSection } from './credit'
import { DiscountsList } from './discounts'
import { PaymentsList, TakePayment } from './payments'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

export function StudentsTab() {
  const { t, i18n } = useTranslation()
  const [q, setQ] = useState('')
  const [student, setStudent] = useState<string | null>(null)
  const term = q.trim()
  const found = useQuery({
    queryKey: ['fees', 'search', term],
    queryFn: () => feesApi.search(term),
    enabled: term.length >= 2,
  })
  const currency = useQuery({
    queryKey: ['fees', 'setup', 'current'],
    queryFn: () => feesApi.setup(),
  }).data?.currency

  // minmax(0, …) here and grid-cols-1 in the account: a wide fee table scrolls inside
  // its column instead of widening the page (WebKit sizes an unnamed grid column by its content).
  return (
    <div className='grid grid-cols-1 gap-4 lg:grid-cols-[minmax(16rem,1fr)_minmax(0,3fr)]'>
      <div className='grid content-start gap-2'>
        <Label htmlFor='fees-find'>{t('fees.students.search')}</Label>
        <Input
          id='fees-find'
          value={q}
          onChange={(e) => setQ(e.target.value)}
        />
        <p className='text-xs text-muted-foreground'>
          {t('fees.students.searchHelp')}
        </p>
        {found.data &&
          (found.data.data.length === 0 ? (
            <p className='text-sm text-muted-foreground'>
              {t('fees.students.none')}
            </p>
          ) : (
            <ul className='grid gap-1'>
              {found.data.data.map((s) => (
                <li key={s.id}>
                  <button
                    type='button'
                    className={`w-full rounded-md border px-3 py-2 text-start text-sm hover:bg-accent ${student === s.id ? 'border-primary' : ''}`}
                    aria-pressed={student === s.id}
                    onClick={() => setStudent(s.id)}
                  >
                    <span className='block font-medium'>{s.name}</span>
                    <span className='block text-xs text-muted-foreground'>
                      {s.number}
                      {currency &&
                        ` · ${t('fees.students.owes', { amount: formatMoney(s.balance, currency, i18n.language) })}`}
                      {s.status !== 'active' &&
                        ` · ${t('fees.students.former')}`}
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          ))}
      </div>
      {student && <AccountView id={student} />}
    </div>
  )
}

function AccountView({ id }: { id: string }) {
  const { t, i18n } = useTranslation()
  const can = useCan()
  const me = useMe()
  const discountsOn = moduleOn(me, 'fees.discounts')
  const setup = useQuery({
    queryKey: ['fees', 'setup', 'current'],
    queryFn: () => feesApi.setup(),
  }).data
  const manage = can('fees.manage')
  const dates = useDates()
  const client = useQueryClient()
  const key = ['fees', 'account', id]
  const account = useQuery({
    queryKey: key,
    queryFn: () => feesApi.account(id),
  })
  const [adding, setAdding] = useState(false)
  const [paying, setPaying] = useState(false)
  const [moving, setMoving] = useState<Charge | null>(null)
  const [cancelling, setCancelling] = useState<Charge | null>(null)
  const [waiving, setWaiving] = useState<Charge | null>(null)
  const data = account.data
  if (!data) return null

  const money = (amount: string) =>
    formatMoney(amount, data.currency, i18n.language)
  const done = (next: Account) => {
    client.setQueryData(key, next)
    void client.invalidateQueries({ queryKey: ['fees', 'search'] })
    toast.success(t('fees.account.done'))
  }

  return (
    <section className='grid min-w-0 grid-cols-1 content-start gap-4'>
      <div>
        <h2 className='flex flex-wrap items-center gap-2 text-lg font-medium'>
          {data.student.name}
          {data.locked && (
            <Badge variant='destructive' title={t('fees.lock.lockedHelp')}>
              {t('fees.lock.locked')}
            </Badge>
          )}
        </h2>
        <p className='text-sm text-muted-foreground'>{data.student.number}</p>
      </div>
      {/* As many boxes per row as fit; a very large amount may wrap instead of widening the page. */}
      <dl className='grid grid-cols-[repeat(auto-fill,minmax(10rem,1fr))] gap-2'>
        {(['charged', 'discount', 'paid', 'balance', 'overdue'] as const).map(
          (k) => (
            <div key={k} className='min-w-0 rounded-md border p-2'>
              <dt className='text-xs text-muted-foreground'>
                {t(`fees.account.${k}`)}
              </dt>
              <dd
                className={`font-medium [overflow-wrap:anywhere] tabular-nums ${k === 'overdue' && data.totals.overdue !== parseMoney('0', data.currency) ? 'text-destructive' : ''}`}
              >
                {money(data.totals[k])}
              </dd>
            </div>
          )
        )}
      </dl>
      {data.charges.length === 0 ? (
        <p className='text-muted-foreground'>{t('fees.account.nothing')}</p>
      ) : (
        <div className='min-w-0 overflow-x-auto rounded-md border'>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t('fees.account.what')}</TableHead>
                <TableHead>{t('fees.account.due')}</TableHead>
                <TableHead className='text-end'>
                  {t('fees.account.amount')}
                </TableHead>
                <TableHead className='text-end'>
                  {t('fees.account.paid')}
                </TableHead>
                <TableHead className='text-end'>
                  {t('fees.account.balance')}
                </TableHead>
                {manage && <TableHead />}
              </TableRow>
            </TableHeader>
            <TableBody>
              {data.charges.map((c) => (
                <TableRow
                  key={c.id}
                  className={c.cancelled ? 'text-muted-foreground' : ''}
                >
                  <TableCell>
                    <div className={c.cancelled ? 'line-through' : ''}>
                      {c.description}
                    </div>
                    <div className='flex flex-wrap gap-1 pt-0.5'>
                      {c.year && (
                        <span className='text-xs text-muted-foreground'>
                          {c.year}
                        </span>
                      )}
                      {c.overdue && (
                        <Badge variant='destructive'>
                          {t('fees.account.overdueBadge')}
                        </Badge>
                      )}
                      {c.moved && (
                        <Badge variant='outline'>
                          {t('fees.account.moved')}
                        </Badge>
                      )}
                      {c.late_fee && (
                        <Badge variant='outline'>
                          {t('fees.account.lateFee')}
                        </Badge>
                      )}
                      {c.by_hand && (
                        <Badge variant='outline'>
                          {t('fees.account.byHand')}
                        </Badge>
                      )}
                      {c.cancelled && (
                        <Badge
                          variant='outline'
                          title={c.cancelled.reason ?? ''}
                        >
                          {t('fees.account.cancelled')}
                        </Badge>
                      )}
                    </div>
                  </TableCell>
                  <TableCell className='whitespace-nowrap'>
                    {dates.day(c.due_on)}
                  </TableCell>
                  <TableCell className='text-end tabular-nums'>
                    {money(c.amount)}
                  </TableCell>
                  <TableCell className='text-end tabular-nums'>
                    {money(c.paid)}
                  </TableCell>
                  <TableCell className='text-end font-medium tabular-nums'>
                    {money(c.balance)}
                  </TableCell>
                  {manage && (
                    <TableCell className='text-end whitespace-nowrap'>
                      {!c.cancelled && (
                        <>
                          <Button
                            size='sm'
                            variant='ghost'
                            aria-label={t('fees.account.moveFor', {
                              what: c.description,
                            })}
                            onClick={() => setMoving(c)}
                          >
                            {t('fees.account.move')}
                          </Button>
                          {c.late_fee && discountsOn ? (
                            <Button
                              size='sm'
                              variant='ghost'
                              aria-label={t('fees.account.waiveFor', {
                                what: c.description,
                              })}
                              onClick={() => setWaiving(c)}
                            >
                              {t('fees.account.waive')}
                            </Button>
                          ) : (
                            <Button
                              size='sm'
                              variant='ghost'
                              aria-label={t('fees.account.cancelFor', {
                                what: c.description,
                              })}
                              onClick={() => setCancelling(c)}
                            >
                              {t('fees.account.cancel')}
                            </Button>
                          )}
                        </>
                      )}
                    </TableCell>
                  )}
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
      <div className='flex flex-wrap gap-2'>
        {can('fees.collect') && (
          <Button onClick={() => setPaying(true)}>{t('fees.pay.take')}</Button>
        )}
        {manage && (
          <Button variant='outline' onClick={() => setAdding(true)}>
            {t('fees.account.add')}
          </Button>
        )}
      </div>
      {discountsOn && (
        <DiscountsList
          account={data}
          setup={setup}
          onChanged={() => {
            void client.invalidateQueries({ queryKey: key })
            void client.invalidateQueries({ queryKey: ['fees', 'search'] })
          }}
        />
      )}
      <CreditSection account={data} />
      <PaymentsList
        account={data}
        onChanged={() => {
          void client.invalidateQueries({ queryKey: key })
          void client.invalidateQueries({ queryKey: ['fees', 'search'] })
        }}
      />
      {paying && (
        <TakePayment
          account={data}
          today={data.today}
          onClose={() => setPaying(false)}
          onDone={() => {
            void client.invalidateQueries({ queryKey: key })
            void client.invalidateQueries({ queryKey: ['fees', 'search'] })
          }}
        />
      )}
      {adding && (
        <AddCharge
          account={data}
          onClose={() => setAdding(false)}
          onDone={done}
        />
      )}
      {moving && (
        <MoveCharge
          charge={moving}
          onClose={() => setMoving(null)}
          onDone={done}
        />
      )}
      {cancelling && (
        <CancelCharge
          charge={cancelling}
          onClose={() => setCancelling(null)}
          onDone={done}
        />
      )}
      {waiving && (
        <WaiveLateFee
          charge={waiving}
          onClose={() => setWaiving(null)}
          onDone={() => {
            void client.invalidateQueries({ queryKey: key })
            void client.invalidateQueries({ queryKey: ['fees', 'search'] })
            toast.success(t('fees.account.done'))
          }}
        />
      )}
    </section>
  )
}

function AddCharge({
  account,
  onClose,
  onDone,
}: {
  account: Account
  onClose: () => void
  onDone: (a: Account) => void
}) {
  const { t } = useTranslation()
  const setup = useQuery({
    queryKey: ['fees', 'setup', 'current'],
    queryFn: () => feesApi.setup(),
  }).data
  const [year, setYear] = useState('')
  const [type, setType] = useState('')
  const [description, setDescription] = useState('')
  const [amount, setAmount] = useState('')
  const [dueOn, setDueOn] = useState('')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const chosenYear = year || setup?.year?.id || ''

  async function save() {
    const value = parseMoney(amount, account.currency)
    if (value === null) {
      setErrors({
        amount: t('fees.plans.needAmount', {
          example: parseMoney('1500', account.currency),
        }),
      })
      return
    }
    setBusy(true)
    setErrors({})
    try {
      onDone(
        await feesApi.addCharge(account.student.id, {
          year: chosenYear,
          type,
          description,
          amount: value,
          due_on: dueOn,
        })
      )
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
            {t('fees.account.addTitle', { name: account.student.name })}
          </DialogTitle>
        </DialogHeader>
        <form
          id='add-charge-form'
          className='grid gap-3'
          onSubmit={(e) => {
            e.preventDefault()
            void save()
          }}
        >
          <div className='flex flex-wrap gap-3'>
            <div className='grid gap-1'>
              <Label htmlFor='charge-year'>{t('fees.year')}</Label>
              <Select value={chosenYear} onValueChange={setYear}>
                <SelectTrigger id='charge-year' className='w-36'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {setup?.years.map((y) => (
                    <SelectItem key={y.id} value={y.id}>
                      {y.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className='grid gap-1'>
              <Label htmlFor='charge-type'>{t('fees.account.type')}</Label>
              <Select value={type} onValueChange={setType}>
                <SelectTrigger id='charge-type' className='w-44'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {setup?.types.map((x) => (
                    <SelectItem key={x.id} value={x.id}>
                      {x.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <Problem text={errors.type} />
            </div>
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='charge-description'>
              {t('fees.account.description')}
            </Label>
            <Input
              id='charge-description'
              value={description}
              maxLength={120}
              onChange={(e) => setDescription(e.target.value)}
            />
            <Problem text={errors.description} />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='charge-amount'>{t('fees.account.amount')}</Label>
            <Input
              id='charge-amount'
              className='w-40'
              inputMode='decimal'
              value={amount}
              maxLength={20}
              onChange={(e) => setAmount(e.target.value)}
            />
            <Problem text={errors.amount} />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='charge-due'>{t('fees.account.due')}</Label>
            <SchoolDateField
              id='charge-due'
              value={dueOn}
              onChange={setDueOn}
            />
            <Problem text={errors.due_on ?? errors.year} />
          </div>
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button
            type='submit'
            form='add-charge-form'
            disabled={busy || type === '' || dueOn === ''}
          >
            {t('app.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function MoveCharge({
  charge,
  onClose,
  onDone,
}: {
  charge: Charge
  onClose: () => void
  onDone: (a: Account) => void
}) {
  const { t } = useTranslation()
  const [dueOn, setDueOn] = useState(charge.due_on)
  const [busy, setBusy] = useState(false)

  async function save() {
    setBusy(true)
    try {
      onDone(await feesApi.moveCharge(charge.id, dueOn))
      onClose()
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>
            {t('fees.account.moveFor', { what: charge.description })}
          </DialogTitle>
        </DialogHeader>
        <div className='grid gap-1'>
          <Label htmlFor='move-due'>{t('fees.account.newDate')}</Label>
          <SchoolDateField id='move-due' value={dueOn} onChange={setDueOn} />
        </div>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button disabled={busy || dueOn === ''} onClick={() => void save()}>
            {t('app.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function CancelCharge({
  charge,
  onClose,
  onDone,
}: {
  charge: Charge
  onClose: () => void
  onDone: (a: Account) => void
}) {
  const { t } = useTranslation()
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)

  async function confirm() {
    setBusy(true)
    try {
      onDone(await feesApi.cancelCharge(charge.id, reason.trim()))
      onClose()
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <ConfirmDialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={t('fees.account.cancelFor', { what: charge.description })}
      desc={t('fees.account.cancelHelp')}
      confirmText={t('fees.account.cancel')}
      destructive
      isLoading={busy}
      disabled={reason.trim() === ''}
      handleConfirm={() => void confirm()}
    >
      <div className='grid gap-1'>
        <Label htmlFor='cancel-reason'>{t('fees.account.reason')}</Label>
        <Input
          id='cancel-reason'
          value={reason}
          maxLength={255}
          onChange={(e) => setReason(e.target.value)}
        />
      </div>
    </ConfirmDialog>
  )
}

function WaiveLateFee({
  charge,
  onClose,
  onDone,
}: {
  charge: Charge
  onClose: () => void
  onDone: () => void
}) {
  const { t } = useTranslation()
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)

  async function confirm() {
    setBusy(true)
    try {
      await feesApi.waive(charge.id, reason.trim())
      onDone()
      onClose()
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <ConfirmDialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={t('fees.account.waiveFor', { what: charge.description })}
      desc={t('fees.account.waiveHelp')}
      confirmText={t('fees.account.waive')}
      isLoading={busy}
      disabled={reason.trim() === ''}
      handleConfirm={() => void confirm()}
    >
      <div className='grid gap-1'>
        <Label htmlFor='waive-reason'>{t('fees.account.reason')}</Label>
        <Input
          id='waive-reason'
          value={reason}
          maxLength={255}
          onChange={(e) => setReason(e.target.value)}
        />
      </div>
    </ConfirmDialog>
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
