import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { compareMoney, formatMoney, parseMoney } from '@/lib/money'
import { useCan, useMe } from '@/lib/session'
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
import { ConfirmDialog } from '@/components/confirm-dialog'
import { SchoolDateField } from '@/components/school-date-field'
import {
  type Account,
  type FeeLockRule,
  feesApi,
  type PayMethod,
  type RefundRow,
} from './api'

const METHODS: PayMethod[] = ['cash', 'bank', 'mobile']

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

function fieldErrors(e: unknown): Record<string, string> | null {
  if (!(e instanceof ApiError) || Object.keys(e.errors).length === 0)
    return null
  return Object.fromEntries(
    Object.entries(e.errors).map(([k, m]) => [k, m[0] ?? ''])
  )
}

/** Everything that changes money on screen: accounts, search balances, the waiting list. */
function useRefresh() {
  const client = useQueryClient()
  return () => {
    void client.invalidateQueries({ queryKey: ['fees', 'account'] })
    void client.invalidateQueries({ queryKey: ['fees', 'search'] })
    void client.invalidateQueries({ queryKey: ['fees', 'waiting'] })
  }
}

const STATUS_VARIANT: Record<
  RefundRow['status'],
  'outline' | 'secondary' | 'destructive' | 'default'
> = {
  waiting: 'outline',
  approved: 'secondary',
  refused: 'destructive',
  paid: 'default',
}

/** Credit of one student (money the school holds for them) and money given back. */
export function CreditSection({ account }: { account: Account }) {
  const { t, i18n } = useTranslation()
  const can = useCan()
  const dates = useDates()
  const [asking, setAsking] = useState(false)
  const [paying, setPaying] = useState<RefundRow | null>(null)
  const zero = parseMoney('0', account.currency) ?? '0'
  const { balance, reserved } = account.credit
  const free = compareMoney(balance, reserved) > 0
  if (compareMoney(balance, zero) === 0 && account.refunds.length === 0)
    return null
  const money = (a: string) => formatMoney(a, account.currency, i18n.language)

  return (
    <section className='grid gap-2'>
      <h3 className='font-medium'>{t('fees.credit.title')}</h3>
      <p className='text-sm'>
        {t('fees.credit.balance', { amount: money(balance) })}
        {compareMoney(reserved, zero) > 0 && (
          <span className='text-muted-foreground'>
            {' '}
            · {t('fees.credit.reserved', { amount: money(reserved) })}
          </span>
        )}
      </p>
      <p className='text-xs text-muted-foreground'>{t('fees.credit.help')}</p>
      {account.refunds.length > 0 && (
        <ul className='grid gap-2'>
          {account.refunds.map((r) => (
            <li
              key={r.id}
              className='flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border px-3 py-2 text-sm'
            >
              <span className='tabular-nums'>{money(r.amount)}</span>
              <span className='text-muted-foreground'>{r.reason}</span>
              <Badge variant={STATUS_VARIANT[r.status]}>
                {t(`fees.credit.status.${r.status}`)}
              </Badge>
              {r.paid_on && (
                <span className='text-muted-foreground'>
                  {dates.day(r.paid_on)} ·{' '}
                  {t(`fees.pay.methods.${r.method ?? 'cash'}`)}
                  {r.reference ? ` · ${r.reference}` : ''}
                </span>
              )}
              {r.status === 'approved' && can('fees.collect') && (
                <Button
                  size='sm'
                  variant='outline'
                  className='ms-auto'
                  onClick={() => setPaying(r)}
                >
                  {t('fees.credit.markPaid')}
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
      {can('fees.manage') && free && (
        <div>
          <Button variant='outline' onClick={() => setAsking(true)}>
            {t('fees.credit.ask')}
          </Button>
        </div>
      )}
      {asking && (
        <AskRefund account={account} onClose={() => setAsking(false)} />
      )}
      {paying && (
        <RefundPaid
          refund={paying}
          today={account.today}
          currency={account.currency}
          onClose={() => setPaying(null)}
        />
      )}
    </section>
  )
}

function AskRefund({
  account,
  onClose,
}: {
  account: Account
  onClose: () => void
}) {
  const { t } = useTranslation()
  const refresh = useRefresh()
  const [amount, setAmount] = useState('')
  const [reason, setReason] = useState('')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function save() {
    const value = parseMoney(amount, account.currency)
    const problems: Record<string, string> = {}
    if (value === null || value === parseMoney('0', account.currency))
      problems.amount = t('fees.pay.needAmount')
    if (reason.trim() === '') problems.reason = t('fees.credit.needReason')
    setErrors(problems)
    if (Object.keys(problems).length > 0) return
    setBusy(true)
    try {
      await feesApi.askRefund(account.student.id, {
        amount: value!,
        reason: reason.trim(),
      })
      toast.success(t('fees.credit.asked'))
      refresh()
      onClose()
    } catch (e) {
      const fields = fieldErrors(e)
      if (fields) setErrors(fields)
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
            {t('fees.credit.askFor', { name: account.student.name })}
          </DialogTitle>
        </DialogHeader>
        <p className='text-sm text-muted-foreground'>
          {t('fees.credit.askHelp')}
        </p>
        <form
          id='refund-form'
          className='grid gap-3'
          onSubmit={(e) => {
            e.preventDefault()
            void save()
          }}
        >
          <div className='grid gap-1'>
            <Label htmlFor='refund-amount'>{t('fees.credit.amount')}</Label>
            <Input
              id='refund-amount'
              className='w-40'
              inputMode='decimal'
              autoFocus
              value={amount}
              maxLength={20}
              onChange={(e) => setAmount(e.target.value)}
            />
            <Problem text={errors.amount} />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='refund-reason'>{t('fees.account.reason')}</Label>
            <Input
              id='refund-reason'
              value={reason}
              maxLength={255}
              onChange={(e) => setReason(e.target.value)}
            />
            <Problem text={errors.reason} />
          </div>
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button type='submit' form='refund-form' disabled={busy}>
            {t('fees.credit.askSave')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** The cashier gave the money back: how and when. */
function RefundPaid({
  refund,
  today,
  currency,
  onClose,
}: {
  refund: RefundRow
  today: string
  currency: string
  onClose: () => void
}) {
  const { t, i18n } = useTranslation()
  const refresh = useRefresh()
  const [method, setMethod] = useState<PayMethod>('cash')
  const [reference, setReference] = useState('')
  const [paidOn, setPaidOn] = useState(today)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function save() {
    if (method !== 'cash' && reference.trim() === '') {
      setErrors({ reference: t('fees.pay.needReference') })
      return
    }
    setBusy(true)
    try {
      await feesApi.refundPaid(refund.id, {
        method,
        reference: method === 'cash' ? null : reference.trim(),
        paid_on: paidOn,
      })
      toast.success(t('fees.credit.paidDone'))
      refresh()
      onClose()
    } catch (e) {
      const fields = fieldErrors(e)
      if (fields) setErrors(fields)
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
            {t('fees.credit.paidTitle', {
              amount: formatMoney(refund.amount, currency, i18n.language),
            })}
          </DialogTitle>
        </DialogHeader>
        <form
          id='refund-paid-form'
          className='grid gap-3'
          onSubmit={(e) => {
            e.preventDefault()
            void save()
          }}
        >
          <div className='grid gap-1'>
            <Label htmlFor='refund-method'>{t('fees.credit.how')}</Label>
            <Select
              value={method}
              onValueChange={(v) => setMethod(v as PayMethod)}
            >
              <SelectTrigger id='refund-method' className='w-40'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {METHODS.map((m) => (
                  <SelectItem key={m} value={m}>
                    {t(`fees.pay.methods.${m}`)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          {method !== 'cash' && (
            <div className='grid gap-1'>
              <Label htmlFor='refund-reference'>
                {t('fees.pay.reference')}
              </Label>
              <Input
                id='refund-reference'
                value={reference}
                maxLength={60}
                onChange={(e) => setReference(e.target.value)}
              />
              <Problem text={errors.reference} />
            </div>
          )}
          <div className='grid gap-1'>
            <Label htmlFor='refund-date'>{t('fees.credit.when')}</Label>
            <SchoolDateField
              id='refund-date'
              value={paidOn}
              onChange={setPaidOn}
            />
            <Problem text={errors.paid_on} />
          </div>
          <Problem text={errors.refund} />
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button type='submit' form='refund-paid-form' disabled={busy}>
            {t('fees.credit.markPaid')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** Money waiting for a decision (owner) or to be given back (cashier), for the whole school. */
export function WaitingTab({ currency }: { currency: string }) {
  const { t, i18n } = useTranslation()
  const me = useMe()
  const can = useCan()
  const dates = useDates()
  const refresh = useRefresh()
  const owner = me?.access?.is_owner === true
  const waiting = useQuery({
    queryKey: ['fees', 'waiting'],
    queryFn: feesApi.waiting,
  })
  const [refusing, setRefusing] = useState<string | null>(null)
  const [reason, setReason] = useState('')
  const [paying, setPaying] = useState<RefundRow | null>(null)
  const [busy, setBusy] = useState(false)
  const data = waiting.data
  if (!data) return null
  const money = (a: string) => formatMoney(a, currency, i18n.language)

  async function act(run: () => Promise<unknown>) {
    setBusy(true)
    try {
      await run()
      toast.success(t('fees.account.done'))
      refresh()
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  if (data.advances.length === 0 && data.refunds.length === 0)
    return <p className='text-muted-foreground'>{t('fees.waiting.none')}</p>

  return (
    <div className='grid gap-6'>
      {data.advances.length > 0 && (
        <section className='grid gap-2'>
          <h3 className='font-medium'>{t('fees.waiting.extra')}</h3>
          <p className='text-sm text-muted-foreground'>
            {t('fees.waiting.extraHelp')}
          </p>
          <ul className='grid gap-2'>
            {data.advances.map((a) => (
              <li
                key={a.id}
                className='flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border px-3 py-2 text-sm'
              >
                <span className='font-medium'>{a.student.name}</span>
                <span className='text-muted-foreground'>
                  {a.student.number}
                </span>
                <span className='tabular-nums'>{money(a.amount)}</span>
                <span className='text-muted-foreground'>
                  {a.receipt_no} · {dates.day(a.paid_on)}
                </span>
                {owner && (
                  <span className='ms-auto flex gap-1'>
                    <Button
                      size='sm'
                      disabled={busy}
                      aria-label={t('fees.waiting.keepFor', {
                        number: a.receipt_no,
                      })}
                      onClick={() =>
                        void act(() => feesApi.approveAdvance(a.id))
                      }
                    >
                      {t('fees.waiting.keep')}
                    </Button>
                    <Button
                      size='sm'
                      variant='outline'
                      disabled={busy}
                      aria-label={t('fees.waiting.giveBackFor', {
                        number: a.receipt_no,
                      })}
                      onClick={() => setRefusing(a.id)}
                    >
                      {t('fees.waiting.giveBack')}
                    </Button>
                  </span>
                )}
              </li>
            ))}
          </ul>
        </section>
      )}
      {data.refunds.length > 0 && (
        <section className='grid gap-2'>
          <h3 className='font-medium'>{t('fees.waiting.refunds')}</h3>
          <ul className='grid gap-2'>
            {data.refunds.map((r) => (
              <li
                key={r.id}
                className='flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border px-3 py-2 text-sm'
              >
                <span className='font-medium'>{r.student.name}</span>
                <span className='tabular-nums'>{money(r.amount)}</span>
                <span className='text-muted-foreground'>{r.reason}</span>
                <Badge variant={STATUS_VARIANT[r.status]}>
                  {t(`fees.credit.status.${r.status}`)}
                </Badge>
                <span className='ms-auto flex gap-1'>
                  {r.status === 'waiting' && owner && (
                    <>
                      <Button
                        size='sm'
                        disabled={busy}
                        onClick={() =>
                          void act(() => feesApi.decideRefund(r.id, true))
                        }
                      >
                        {t('fees.waiting.approve')}
                      </Button>
                      <Button
                        size='sm'
                        variant='outline'
                        disabled={busy}
                        onClick={() =>
                          void act(() => feesApi.decideRefund(r.id, false))
                        }
                      >
                        {t('fees.waiting.refuse')}
                      </Button>
                    </>
                  )}
                  {r.status === 'approved' && can('fees.collect') && (
                    <Button
                      size='sm'
                      variant='outline'
                      onClick={() => setPaying(r)}
                    >
                      {t('fees.credit.markPaid')}
                    </Button>
                  )}
                </span>
              </li>
            ))}
          </ul>
        </section>
      )}
      <ConfirmDialog
        open={refusing !== null}
        onOpenChange={(o) => {
          if (!o) {
            setRefusing(null)
            setReason('')
          }
        }}
        title={t('fees.waiting.giveBack')}
        desc={t('fees.waiting.giveBackHelp')}
        confirmText={t('fees.waiting.giveBack')}
        isLoading={busy}
        disabled={reason.trim() === ''}
        handleConfirm={() => {
          const id = refusing
          if (!id) return
          void act(async () => {
            await feesApi.refuseAdvance(id, reason.trim())
            setRefusing(null)
            setReason('')
          })
        }}
      >
        <div className='grid gap-1'>
          <Label htmlFor='refuse-reason'>{t('fees.account.reason')}</Label>
          <Input
            id='refuse-reason'
            value={reason}
            maxLength={255}
            onChange={(e) => setReason(e.target.value)}
          />
        </div>
      </ConfirmDialog>
      {paying && (
        <RefundPaid
          refund={paying}
          today={data.today}
          currency={currency}
          onClose={() => setPaying(null)}
        />
      )}
    </div>
  )
}

/** The fee lock (D97): off at first; on = results are held while more than the minimum is overdue. Owner only (D109). */
export function LockCard({ currency }: { currency: string }) {
  const { t } = useTranslation()
  const me = useMe()
  const client = useQueryClient()
  const lock = useQuery({ queryKey: ['fees', 'lock'], queryFn: feesApi.lock })
  if (!lock.data) return null

  return (
    <LockForm
      key={`${lock.data.on}-${lock.data.minimum}`}
      rule={lock.data}
      currency={currency}
      // Hiding results is the owner's decision (D109).
      editable={me?.access?.is_owner === true}
      onSaved={(next) => {
        client.setQueryData(['fees', 'lock'], next)
        void client.invalidateQueries({ queryKey: ['fees', 'account'] })
        toast.success(t('fees.rules.saved'))
      }}
    />
  )
}

function LockForm({
  rule,
  currency,
  editable,
  onSaved,
}: {
  rule: FeeLockRule
  currency: string
  editable: boolean
  onSaved: (r: FeeLockRule) => void
}) {
  const { t } = useTranslation()
  const [on, setOn] = useState(rule.on)
  const [minimum, setMinimum] = useState(rule.minimum)
  const [error, setError] = useState<string | undefined>()
  const [busy, setBusy] = useState(false)

  async function save() {
    const value = parseMoney(minimum, currency)
    if (value === null) {
      setError(t('fees.lock.needMinimum'))
      return
    }
    setError(undefined)
    setBusy(true)
    try {
      onSaved(await feesApi.saveLock({ on, minimum: value }))
    } catch (e) {
      const fields = fieldErrors(e)
      if (fields) setError(fields.minimum ?? Object.values(fields)[0])
      else failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <form
      className='grid content-start gap-3 rounded-lg border p-4'
      onSubmit={(e) => {
        e.preventDefault()
        void save()
      }}
    >
      <h3 className='font-medium'>{t('fees.lock.title')}</h3>
      <p className='text-sm text-muted-foreground'>{t('fees.lock.help')}</p>
      <label className='flex items-center gap-2 text-sm'>
        <Checkbox
          checked={on}
          disabled={!editable}
          onCheckedChange={(c) => setOn(c === true)}
        />
        {t('fees.lock.on')}
      </label>
      <div className='grid gap-1'>
        <Label htmlFor='lock-minimum'>{t('fees.lock.minimum')}</Label>
        <Input
          id='lock-minimum'
          className='w-40'
          inputMode='decimal'
          value={minimum}
          maxLength={20}
          disabled={!editable}
          onChange={(e) => setMinimum(e.target.value)}
        />
        <Problem text={error} />
      </div>
      {editable && (
        <div>
          <Button type='submit' disabled={busy}>
            {t('fees.lock.save')}
          </Button>
        </div>
      )}
    </form>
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
