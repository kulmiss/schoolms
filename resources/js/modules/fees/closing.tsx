import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import {
  compareMoney,
  formatMoney,
  parseMoney,
  subtractMoney,
} from '@/lib/money'
import { useCan } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { SchoolDateField } from '@/components/school-date-field'
import { type CashierDay, type ClosingRow, feesApi } from './api'

type T = ReturnType<typeof useTranslation>['t']

function differenceText(t: T, diff: string, money: (a: string) => string) {
  const sign = compareMoney(diff, zeroLike(diff))
  if (sign === 0) return t('fees.closing.exact')
  const amount = money(diff.replace(/^-/, ''))
  return sign < 0
    ? t('fees.closing.short', { amount })
    : t('fees.closing.over', { amount })
}

/** "0" with the same decimals as the amount, so compareMoney compares like with like. */
function zeroLike(amount: string): string {
  const decimals = amount.split('.')[1]?.length ?? 0
  return decimals === 0 ? '0' : `0.${'0'.repeat(decimals)}`
}

/** Cash: the cashier's own day (close it) and the closings list. */
export function CashTab({ currency }: { currency: string }) {
  const can = useCan()
  return (
    <div className='grid gap-8'>
      {can('fees.collect') && <MyDay currency={currency} />}
      <ClosingsList currency={currency} />
    </div>
  )
}

function MyDay({ currency }: { currency: string }) {
  const { t, i18n } = useTranslation()
  const [day, setDay] = useState<string | null>(null)
  const query = useQuery({
    queryKey: ['fees', 'closing', day ?? 'today'],
    queryFn: () => feesApi.cashierDay(day ?? ''),
  })
  const data = query.data
  const money = (a: string) => formatMoney(a, currency, i18n.language)
  if (!data) return null

  return (
    <section className='grid gap-3'>
      <h3 className='font-medium'>{t('fees.closing.myDay')}</h3>
      <div className='grid w-fit gap-1'>
        <Label htmlFor='closing-day'>{t('fees.closing.day')}</Label>
        <SchoolDateField id='closing-day' value={data.day} onChange={setDay} />
      </div>
      <dl className='grid grid-cols-2 gap-x-6 gap-y-1 text-sm sm:grid-cols-3'>
        <Item
          label={t('fees.closing.receipts')}
          value={String(data.totals.receipts)}
        />
        <Item
          label={t('fees.closing.cashIn')}
          value={money(data.totals.cash)}
        />
        <Item
          label={t('fees.closing.cashOut')}
          value={money(data.totals.cash_out)}
        />
        <Item
          label={t('fees.closing.expected')}
          value={money(data.totals.expected_cash)}
          strong
        />
        <Item label={t('fees.closing.bank')} value={money(data.totals.bank)} />
        <Item
          label={t('fees.closing.mobile')}
          value={money(data.totals.mobile)}
        />
      </dl>
      {data.receipts.length > 0 && (
        <details className='text-sm'>
          <summary className='cursor-pointer'>
            {t('fees.closing.showReceipts')}
          </summary>
          <ul className='mt-2 grid gap-1'>
            {data.receipts.map((r) => (
              <li
                key={r.id}
                className={r.voided ? 'text-muted-foreground line-through' : ''}
              >
                {r.receipt_no} · {r.student} ·{' '}
                {t(`fees.pay.methods.${r.method}`)}
                {r.reference ? ` (${r.reference})` : ''} · {money(r.amount)}
              </li>
            ))}
            {data.cash_out.map((r) => (
              <li key={r.id}>
                {t('fees.closing.givenBack')} · {r.student} · {money(r.amount)}
              </li>
            ))}
          </ul>
        </details>
      )}
      {data.closing ? (
        <ClosedNote closing={data.closing} money={money} />
      ) : (
        <CloseForm key={data.day} data={data} currency={currency} />
      )}
    </section>
  )
}

function Item({
  label,
  value,
  strong = false,
}: {
  label: string
  value: string
  strong?: boolean
}) {
  return (
    <div className='min-w-0'>
      <dt className='text-muted-foreground'>{label}</dt>
      <dd
        className={`[overflow-wrap:anywhere] tabular-nums ${strong ? 'font-semibold' : ''}`}
      >
        {value}
      </dd>
    </div>
  )
}

function ClosedNote({
  closing,
  money,
}: {
  closing: ClosingRow
  money: (a: string) => string
}) {
  const { t } = useTranslation()
  return (
    <p className='rounded-md border bg-muted/40 p-3 text-sm' role='status'>
      {t('fees.closing.closedNote', { counted: money(closing.counted_cash) })}{' '}
      {differenceText(t, closing.difference, money)}
      {closing.reason ? ` · ${closing.reason}` : ''}
    </p>
  )
}

function CloseForm({ data, currency }: { data: CashierDay; currency: string }) {
  const { t, i18n } = useTranslation()
  const client = useQueryClient()
  const [counted, setCounted] = useState('')
  const [reason, setReason] = useState('')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const [confirming, setConfirming] = useState(false)
  const money = (a: string) => formatMoney(a, currency, i18n.language)
  const value = parseMoney(counted, currency)
  const expected = data.totals.expected_cash
  const differs = value !== null && compareMoney(value, expected) !== 0

  function check(): boolean {
    const problems: Record<string, string> = {}
    if (value === null) problems.counted = t('fees.closing.needCounted')
    if (differs && reason.trim() === '')
      problems.reason = t('fees.closing.needReason')
    setErrors(problems)
    return Object.keys(problems).length === 0
  }

  async function close() {
    setBusy(true)
    try {
      await feesApi.closeDay({
        day: data.day,
        counted: value!,
        reason: differs ? reason.trim() : null,
      })
      toast.success(t('fees.closing.closed'))
      setConfirming(false)
      void client.invalidateQueries({ queryKey: ['fees', 'closing'] })
      void client.invalidateQueries({ queryKey: ['fees', 'closings'] })
    } catch (e) {
      setConfirming(false)
      if (e instanceof ApiError && Object.keys(e.errors).length > 0)
        setErrors(
          Object.fromEntries(
            Object.entries(e.errors).map(([k, m]) => [k, m[0] ?? ''])
          )
        )
      else toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <form
      className='grid gap-3'
      onSubmit={(e) => {
        e.preventDefault()
        if (check()) setConfirming(true)
      }}
    >
      <div className='grid gap-1'>
        <Label htmlFor='closing-counted'>{t('fees.closing.counted')}</Label>
        <Input
          id='closing-counted'
          className='w-40'
          inputMode='decimal'
          maxLength={20}
          value={counted}
          onChange={(e) => setCounted(e.target.value)}
        />
        {value !== null && (
          <p className='text-sm' aria-live='polite'>
            {differenceText(t, subtractMoney(value, expected), money)}
          </p>
        )}
        <Problem text={errors.counted} />
      </div>
      {differs && (
        <div className='grid gap-1'>
          <Label htmlFor='closing-reason'>{t('fees.closing.reason')}</Label>
          <Input
            id='closing-reason'
            maxLength={255}
            value={reason}
            onChange={(e) => setReason(e.target.value)}
          />
          <Problem text={errors.reason} />
        </div>
      )}
      <Problem text={errors.day} />
      <div>
        <Button type='submit' disabled={busy}>
          {t('fees.closing.close')}
        </Button>
      </div>
      <ConfirmDialog
        open={confirming}
        onOpenChange={setConfirming}
        title={t('fees.closing.confirmTitle')}
        desc={t('fees.closing.confirmHelp')}
        confirmText={t('fees.closing.close')}
        isLoading={busy}
        handleConfirm={() => void close()}
      />
    </form>
  )
}

function ClosingsList({ currency }: { currency: string }) {
  const { t, i18n } = useTranslation()
  const can = useCan()
  const dates = useDates()
  const client = useQueryClient()
  const [range, setRange] = useState<{ from: string; to: string } | null>(null)
  const [reopening, setReopening] = useState<ClosingRow | null>(null)
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)
  const list = useQuery({
    queryKey: ['fees', 'closings', range?.from ?? 'month', range?.to ?? ''],
    queryFn: () => feesApi.closings(range?.from, range?.to),
  })
  const money = (a: string) => formatMoney(a, currency, i18n.language)
  const data = list.data

  async function reopen() {
    if (!reopening) return
    setBusy(true)
    try {
      await feesApi.reopenDay(reopening.id, reason.trim())
      toast.success(t('fees.closing.reopened'))
      setReopening(null)
      setReason('')
      void client.invalidateQueries({ queryKey: ['fees', 'closings'] })
      void client.invalidateQueries({ queryKey: ['fees', 'closing'] })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className='grid gap-3'>
      <h3 className='font-medium'>{t('fees.closing.list')}</h3>
      <div className='flex flex-wrap gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='closings-from'>{t('fees.closing.from')}</Label>
          <SchoolDateField
            id='closings-from'
            value={range?.from ?? data?.from ?? ''}
            onChange={(v) =>
              setRange({ from: v, to: range?.to ?? data?.to ?? v })
            }
          />
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='closings-to'>{t('fees.closing.to')}</Label>
          <SchoolDateField
            id='closings-to'
            value={range?.to ?? data?.to ?? ''}
            onChange={(v) =>
              setRange({ from: range?.from ?? data?.from ?? v, to: v })
            }
          />
        </div>
      </div>
      {list.error instanceof ApiError && (
        <p className='text-sm text-destructive' role='alert'>
          {list.error.message}
        </p>
      )}
      {data && data.per_cashier.length > 0 && (
        <div className='overflow-x-auto rounded-md border'>
          <table className='w-full border-collapse text-sm'>
            <caption className='sr-only'>
              {t('fees.closing.perCashier')}
            </caption>
            <thead>
              <tr className='border-b text-left'>
                <th scope='col' className='p-2'>
                  {t('fees.closing.cashier')}
                </th>
                <th scope='col' className='p-2 text-right'>
                  {t('fees.closing.days')}
                </th>
                <th scope='col' className='p-2 text-right'>
                  {t('fees.closing.expected')}
                </th>
                <th scope='col' className='p-2 text-right'>
                  {t('fees.closing.countedShort')}
                </th>
                <th scope='col' className='p-2 text-right'>
                  {t('fees.closing.difference')}
                </th>
                <th scope='col' className='hidden p-2 text-right sm:table-cell'>
                  {t('fees.closing.bank')}
                </th>
                <th scope='col' className='hidden p-2 text-right sm:table-cell'>
                  {t('fees.closing.mobile')}
                </th>
              </tr>
            </thead>
            <tbody>
              {data.per_cashier.map((c) => (
                <tr key={c.cashier} className='border-b last:border-0'>
                  <td className='p-2'>{c.cashier}</td>
                  <td className='p-2 text-right'>{c.days}</td>
                  <td className='p-2 text-right tabular-nums'>
                    {money(c.expected_cash)}
                  </td>
                  <td className='p-2 text-right tabular-nums'>
                    {money(c.counted_cash)}
                  </td>
                  <td className='p-2 text-right tabular-nums'>
                    {money(c.difference)}
                  </td>
                  <td className='hidden p-2 text-right tabular-nums sm:table-cell'>
                    {money(c.bank)}
                  </td>
                  <td className='hidden p-2 text-right tabular-nums sm:table-cell'>
                    {money(c.mobile)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {data && data.not_closed.length > 0 && (
        <div className='rounded-md border border-amber-500/40 bg-amber-500/10 p-3 text-sm'>
          <p className='font-medium'>{t('fees.closing.notClosed')}</p>
          <ul>
            {data.not_closed.map((n) => (
              <li key={`${n.cashier}-${n.day}`}>
                {dates.day(n.day)} · {n.cashier} ·{' '}
                {t('fees.closing.receiptCount', { count: n.receipts })}
              </li>
            ))}
          </ul>
        </div>
      )}
      {data && data.closings.length === 0 && (
        <p className='text-muted-foreground'>{t('fees.closing.noneYet')}</p>
      )}
      {data && data.closings.length > 0 && (
        <ul className='grid gap-2'>
          {data.closings.map((c) => (
            <li
              key={c.id}
              className={`flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border px-3 py-2 text-sm ${c.reopened ? 'opacity-60' : ''}`}
            >
              <span className='font-medium'>{dates.day(c.day)}</span>
              <span>{c.cashier}</span>
              <span className='tabular-nums'>
                {t('fees.closing.countedOf', {
                  counted: money(c.counted_cash),
                  expected: money(c.expected_cash),
                })}
              </span>
              <span>{differenceText(t, c.difference, money)}</span>
              {c.reason && (
                <span className='text-muted-foreground'>{c.reason}</span>
              )}
              {c.changed_since && !c.reopened && (
                <Badge variant='destructive'>{t('fees.closing.changed')}</Badge>
              )}
              {c.reopened && (
                <Badge variant='outline' title={c.reopened.reason ?? ''}>
                  {t('fees.closing.reopenedBy', { name: c.reopened.by })}
                </Badge>
              )}
              {!c.reopened && can('fees.reopen_day') && (
                <Button
                  size='sm'
                  variant='outline'
                  className='ms-auto'
                  aria-label={t('fees.closing.reopenFor', {
                    name: c.cashier,
                    day: dates.day(c.day),
                  })}
                  onClick={() => setReopening(c)}
                >
                  {t('fees.closing.reopen')}
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
      <ConfirmDialog
        open={reopening !== null}
        onOpenChange={(o) => {
          if (!o) {
            setReopening(null)
            setReason('')
          }
        }}
        title={t('fees.closing.reopen')}
        desc={t('fees.closing.reopenHelp')}
        confirmText={t('fees.closing.reopen')}
        isLoading={busy}
        disabled={reason.trim() === ''}
        handleConfirm={() => void reopen()}
      >
        <div className='grid gap-1'>
          <Label htmlFor='reopen-reason'>{t('fees.account.reason')}</Label>
          <Input
            id='reopen-reason'
            value={reason}
            maxLength={255}
            onChange={(e) => setReason(e.target.value)}
          />
        </div>
      </ConfirmDialog>
    </section>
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
