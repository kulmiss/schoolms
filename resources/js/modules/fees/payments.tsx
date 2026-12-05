import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { compareMoney, formatMoney, parseMoney } from '@/lib/money'
import { useCan } from '@/lib/session'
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
  feesApi,
  openPdf,
  type PaymentRow,
  type PayMethod,
} from './api'

const METHODS: PayMethod[] = ['cash', 'bank', 'mobile']

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** Opens a receipt; the paper is remembered on this device (till printers stay till printers). */
async function printReceipt(
  id: string,
  paper: 'A4' | 'R80',
  errorText: string
) {
  try {
    localStorage.setItem('fees.receiptPaper', paper)
  } catch {
    // Private mode: nothing to remember.
  }
  try {
    await openPdf(feesApi.receiptPath(id, paper))
  } catch (e) {
    failed(e, errorText)
  }
}

function lastPaper(): 'A4' | 'R80' {
  try {
    return localStorage.getItem('fees.receiptPaper') === 'R80' ? 'R80' : 'A4'
  } catch {
    return 'A4'
  }
}

/** Money received for one student: amount, how, when, and (if wanted) what it pays. */
export function TakePayment({
  account,
  today,
  onClose,
  onDone,
}: {
  account: Account
  today: string
  onClose: () => void
  onDone: (receipt: { id: string; receipt_no: string }) => void
}) {
  const { t, i18n } = useTranslation()
  const currency = account.currency
  const open = account.charges.filter(
    (c) => !c.cancelled && c.balance !== parseMoney('0', currency)
  )
  const [amount, setAmount] = useState('')
  const [method, setMethod] = useState<PayMethod>('cash')
  const [reference, setReference] = useState('')
  const [paidOn, setPaidOn] = useState(today)
  const [note, setNote] = useState('')
  const [choose, setChoose] = useState(false)
  const [keepExtra, setKeepExtra] = useState(false)
  const [parts, setParts] = useState<Record<string, string>>({})
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function save() {
    const value = parseMoney(amount, currency)
    const problems: Record<string, string> = {}
    if (value === null || value === parseMoney('0', currency))
      problems.amount = t('fees.pay.needAmount')
    if (method !== 'cash' && reference.trim() === '')
      problems.reference = t('fees.pay.needReference')
    // More than is owed only when the cashier says so; the owner then decides (D92).
    const extra =
      value !== null && compareMoney(value, account.totals.balance) > 0
    if (extra && !keepExtra) problems.amount = t('fees.pay.tooMuch')
    let split: { charge: string; amount: string }[] | null = null
    if (choose) {
      split = []
      for (const c of open) {
        const text = (parts[c.id] ?? '').trim()
        if (text === '') continue
        const part = parseMoney(text, currency)
        if (part === null) problems[`part.${c.id}`] = t('fees.pay.needAmount')
        else split.push({ charge: c.id, amount: part })
      }
    }
    setErrors(problems)
    if (Object.keys(problems).length > 0) return

    setBusy(true)
    try {
      const receipt = await feesApi.pay(account.student.id, {
        amount: value!,
        method,
        reference: method === 'cash' ? null : reference.trim(),
        paid_on: paidOn,
        note: note.trim() === '' ? null : note.trim(),
        split,
        extra,
      })
      // Opening the receipt needs a click (browsers block tabs opened after waiting).
      toast.success(
        t('fees.pay.done', {
          number: receipt.receipt_no,
          amount: formatMoney(receipt.amount, currency, i18n.language),
        }),
        {
          action: {
            label: t('fees.pay.print'),
            onClick: () =>
              void printReceipt(receipt.id, lastPaper(), t('app.error')),
          },
        }
      )
      onDone(receipt)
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

  const typed = parseMoney(amount, currency)
  const overpaid =
    typed !== null && compareMoney(typed, account.totals.balance) > 0

  const splitError = Object.entries(errors).find(([k]) =>
    k.startsWith('split')
  )?.[1]

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto'>
        <DialogHeader>
          <DialogTitle>
            {t('fees.pay.title', { name: account.student.name })}
          </DialogTitle>
        </DialogHeader>
        <p className='text-sm text-muted-foreground'>
          {t('fees.pay.owes', {
            amount: formatMoney(
              account.totals.balance,
              currency,
              i18n.language
            ),
          })}
        </p>
        <form
          id='pay-form'
          className='grid gap-3'
          onSubmit={(e) => {
            e.preventDefault()
            void save()
          }}
        >
          <div className='flex flex-wrap gap-3'>
            <div className='grid gap-1'>
              <Label htmlFor='pay-amount'>{t('fees.pay.amount')}</Label>
              <Input
                id='pay-amount'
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
              <Label htmlFor='pay-method'>{t('fees.pay.method')}</Label>
              <Select
                value={method}
                onValueChange={(v) => setMethod(v as PayMethod)}
              >
                <SelectTrigger id='pay-method' className='w-40'>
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
          </div>
          {method !== 'cash' && (
            <div className='grid gap-1'>
              <Label htmlFor='pay-reference'>{t('fees.pay.reference')}</Label>
              <Input
                id='pay-reference'
                value={reference}
                maxLength={60}
                onChange={(e) => setReference(e.target.value)}
              />
              <Problem text={errors.reference} />
            </div>
          )}
          <div className='grid gap-1'>
            <Label htmlFor='pay-date'>{t('fees.pay.date')}</Label>
            <SchoolDateField
              id='pay-date'
              value={paidOn}
              onChange={setPaidOn}
            />
            <Problem text={errors.paid_on} />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='pay-note'>{t('fees.pay.note')}</Label>
            <Input
              id='pay-note'
              value={note}
              maxLength={255}
              onChange={(e) => setNote(e.target.value)}
            />
          </div>
          {overpaid && (
            <label className='flex items-start gap-2 rounded-md border border-amber-500/40 bg-amber-500/10 p-2 text-sm'>
              <Checkbox
                className='mt-0.5'
                checked={keepExtra}
                onCheckedChange={(c) => setKeepExtra(c === true)}
              />
              {t('fees.pay.keepExtra')}
            </label>
          )}
          {open.length > 1 && (
            <label className='flex items-center gap-2 text-sm'>
              <Checkbox
                checked={choose}
                onCheckedChange={(c) => setChoose(c === true)}
              />
              {t('fees.pay.choose')}
            </label>
          )}
          {!choose && (
            <p className='text-xs text-muted-foreground'>
              {t('fees.pay.oldestFirst')}
            </p>
          )}
          {choose && (
            <ul className='grid gap-2'>
              {open.map((c) => (
                <li key={c.id} className='grid gap-1'>
                  <Label htmlFor={`part-${c.id}`} className='font-normal'>
                    {c.description} ·{' '}
                    {t('fees.pay.left', {
                      amount: formatMoney(c.balance, currency, i18n.language),
                    })}
                  </Label>
                  <Input
                    id={`part-${c.id}`}
                    className='w-40'
                    inputMode='decimal'
                    value={parts[c.id] ?? ''}
                    maxLength={20}
                    onChange={(e) =>
                      setParts((p) => ({ ...p, [c.id]: e.target.value }))
                    }
                  />
                  <Problem text={errors[`part.${c.id}`]} />
                </li>
              ))}
            </ul>
          )}
          <Problem text={splitError} />
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button type='submit' form='pay-form' disabled={busy}>
            {t('fees.pay.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** Receipts of one student: print again (A4 or till roll), void with a reason. */
export function PaymentsList({
  account,
  onChanged,
}: {
  account: Account
  onChanged: () => void
}) {
  const { t, i18n } = useTranslation()
  const can = useCan()
  const dates = useDates()
  const [voiding, setVoiding] = useState<PaymentRow | null>(null)
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)

  if (account.payments.length === 0) return null

  async function confirmVoid() {
    if (!voiding) return
    setBusy(true)
    try {
      await feesApi.voidPayment(voiding.id, reason.trim())
      toast.success(t('fees.pay.voided'))
      setVoiding(null)
      setReason('')
      onChanged()
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className='grid gap-2'>
      <h3 className='font-medium'>{t('fees.pay.receipts')}</h3>
      <ul className='grid gap-2'>
        {account.payments.map((p) => (
          <li
            key={p.id}
            className='flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border px-3 py-2 text-sm'
          >
            <span className='font-medium tabular-nums'>{p.receipt_no}</span>
            <span>{dates.day(p.paid_on)}</span>
            <span className='tabular-nums'>
              {formatMoney(p.amount, account.currency, i18n.language)}
            </span>
            <span className='text-muted-foreground'>
              {t(`fees.pay.methods.${p.method}`)}
              {p.reference ? ` · ${p.reference}` : ''}
            </span>
            {p.advance_status && (
              <Badge variant='outline'>
                {t(`fees.pay.extra.${p.advance_status}`, {
                  amount: formatMoney(
                    p.advance,
                    account.currency,
                    i18n.language
                  ),
                })}
              </Badge>
            )}
            {p.voided && (
              <Badge variant='destructive' title={p.voided.reason ?? ''}>
                {t('fees.pay.void')}
              </Badge>
            )}
            <span className='ms-auto flex gap-1'>
              <Button
                size='sm'
                variant='outline'
                aria-label={t('fees.pay.printFor', { number: p.receipt_no })}
                onClick={() =>
                  void printReceipt(p.id, lastPaper(), t('app.error'))
                }
              >
                {t('fees.pay.print')}
              </Button>
              <Button
                size='sm'
                variant='ghost'
                aria-label={t('fees.pay.printRollFor', {
                  number: p.receipt_no,
                })}
                onClick={() =>
                  void printReceipt(
                    p.id,
                    lastPaper() === 'R80' ? 'A4' : 'R80',
                    t('app.error')
                  )
                }
              >
                {lastPaper() === 'R80'
                  ? t('fees.pay.printA4')
                  : t('fees.pay.printRoll')}
              </Button>
              {can('fees.void') && !p.voided && (
                <Button
                  size='sm'
                  variant='ghost'
                  aria-label={t('fees.pay.voidFor', { number: p.receipt_no })}
                  onClick={() => setVoiding(p)}
                >
                  {t('fees.pay.voidAction')}
                </Button>
              )}
            </span>
          </li>
        ))}
      </ul>
      <ConfirmDialog
        open={voiding !== null}
        onOpenChange={(o) => {
          if (!o) {
            setVoiding(null)
            setReason('')
          }
        }}
        title={t('fees.pay.voidFor', { number: voiding?.receipt_no })}
        desc={t('fees.pay.voidHelp')}
        confirmText={t('fees.pay.voidAction')}
        destructive
        isLoading={busy}
        disabled={reason.trim() === ''}
        handleConfirm={() => void confirmVoid()}
      >
        <div className='grid gap-1'>
          <Label htmlFor='void-reason'>{t('fees.account.reason')}</Label>
          <Input
            id='void-reason'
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
