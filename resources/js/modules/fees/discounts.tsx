import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { formatMoney, parseMoney } from '@/lib/money'
import { useCan, useMe } from '@/lib/session'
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
import {
  type Account,
  type DiscountRow,
  type FeeRules,
  type FeeSetup,
  feesApi,
} from './api'

const PERCENT = /^\d{1,3}(\.\d{1,2})?$/

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

function fieldErrors(e: unknown): Record<string, string> | null {
  return e instanceof ApiError && Object.keys(e.errors).length > 0
    ? Object.fromEntries(
        Object.entries(e.errors).map(([k, m]) => [k, m[0] ?? ''])
      )
    : null
}

/** A student's discounts and scholarships; owner/principal may give or end them (D102). */
export function DiscountsList({
  account,
  setup,
  onChanged,
}: {
  account: Account
  setup: FeeSetup | undefined
  onChanged: () => void
}) {
  const { t, i18n } = useTranslation()
  const can = useCan()
  const may = can('fees.discount')
  const [giving, setGiving] = useState(false)
  const [ending, setEnding] = useState<DiscountRow | null>(null)
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)

  if (account.discounts.length === 0 && !may) return null

  async function end() {
    if (!ending) return
    setBusy(true)
    try {
      await feesApi.endDiscount(ending.id, reason.trim())
      toast.success(t('fees.discounts.ended'))
      setEnding(null)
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
      <h3 className='font-medium'>{t('fees.discounts.title')}</h3>
      {account.discounts.length === 0 && (
        <p className='text-sm text-muted-foreground'>
          {t('fees.discounts.none')}
        </p>
      )}
      <ul className='grid gap-2'>
        {account.discounts.map((d) => (
          <li
            key={d.id}
            className='flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border px-3 py-2 text-sm'
          >
            <span className='font-medium'>{d.name}</span>
            <span className='tabular-nums'>
              {d.kind === 'percent'
                ? `${d.value}%`
                : formatMoney(d.value, account.currency, i18n.language)}
            </span>
            <span className='text-muted-foreground'>
              {d.types.map((x) => x.name).join(', ')} · {d.year}
            </span>
            {d.ended && (
              <Badge variant='outline' title={d.ended.reason ?? ''}>
                {t('fees.discounts.endedBadge')}
              </Badge>
            )}
            {may && !d.ended && (
              <Button
                size='sm'
                variant='ghost'
                className='ms-auto'
                aria-label={t('fees.discounts.endFor', { name: d.name })}
                onClick={() => setEnding(d)}
              >
                {t('fees.discounts.end')}
              </Button>
            )}
          </li>
        ))}
      </ul>
      {may && setup && (
        <Button
          variant='outline'
          className='w-fit'
          onClick={() => setGiving(true)}
        >
          {t('fees.discounts.give')}
        </Button>
      )}
      {giving && setup && (
        <GiveDiscount
          account={account}
          setup={setup}
          onClose={() => setGiving(false)}
          onDone={onChanged}
        />
      )}
      <ConfirmDialog
        open={ending !== null}
        onOpenChange={(o) => {
          if (!o) {
            setEnding(null)
            setReason('')
          }
        }}
        title={t('fees.discounts.endFor', { name: ending?.name })}
        desc={t('fees.discounts.endHelp')}
        confirmText={t('fees.discounts.end')}
        destructive
        isLoading={busy}
        disabled={reason.trim() === ''}
        handleConfirm={() => void end()}
      >
        <div className='grid gap-1'>
          <Label htmlFor='end-reason'>{t('fees.account.reason')}</Label>
          <Input
            id='end-reason'
            value={reason}
            maxLength={255}
            onChange={(e) => setReason(e.target.value)}
          />
        </div>
      </ConfirmDialog>
    </section>
  )
}

function GiveDiscount({
  account,
  setup,
  onClose,
  onDone,
}: {
  account: Account
  setup: FeeSetup
  onClose: () => void
  onDone: () => void
}) {
  const { t } = useTranslation()
  const [year, setYear] = useState(setup.year?.id ?? '')
  const [name, setName] = useState('')
  const [kind, setKind] = useState<'percent' | 'fixed'>('percent')
  const [value, setValue] = useState('')
  const [types, setTypes] = useState<string[]>([])
  const [reason, setReason] = useState('')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function save() {
    const problems: Record<string, string> = {}
    const amount =
      kind === 'percent'
        ? PERCENT.test(value.trim())
          ? value.trim()
          : null
        : parseMoney(value, account.currency)
    if (amount === null)
      problems.value =
        kind === 'percent'
          ? t('fees.discounts.needPercent')
          : t('fees.pay.needAmount')
    if (types.length === 0) problems.types = t('fees.discounts.needTypes')
    if (name.trim() === '') problems.name = t('fees.discounts.needName')
    if (reason.trim() === '') problems.reason = t('fees.discounts.needReason')
    setErrors(problems)
    if (Object.keys(problems).length > 0) return

    setBusy(true)
    try {
      await feesApi.giveDiscount(account.student.id, {
        year,
        name: name.trim(),
        kind,
        value: amount!,
        types,
        reason: reason.trim(),
      })
      toast.success(t('fees.discounts.given'))
      onDone()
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
      <DialogContent className='max-h-[90vh] overflow-y-auto'>
        <DialogHeader>
          <DialogTitle>
            {t('fees.discounts.giveTo', { name: account.student.name })}
          </DialogTitle>
        </DialogHeader>
        <form
          id='discount-form'
          className='grid gap-3'
          onSubmit={(e) => {
            e.preventDefault()
            void save()
          }}
        >
          <div className='grid gap-1'>
            <Label htmlFor='discount-name'>{t('fees.discounts.name')}</Label>
            <Input
              id='discount-name'
              value={name}
              maxLength={80}
              placeholder={t('fees.discounts.namePlaceholder')}
              onChange={(e) => setName(e.target.value)}
            />
            <Problem text={errors.name} />
          </div>
          <div className='flex flex-wrap gap-3'>
            <div className='grid gap-1'>
              <Label htmlFor='discount-year'>{t('fees.year')}</Label>
              <Select value={year} onValueChange={setYear}>
                <SelectTrigger id='discount-year' className='w-36'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {setup.years.map((y) => (
                    <SelectItem key={y.id} value={y.id}>
                      {y.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className='grid gap-1'>
              <Label htmlFor='discount-kind'>{t('fees.discounts.kind')}</Label>
              <Select
                value={kind}
                onValueChange={(v) => setKind(v as 'percent' | 'fixed')}
              >
                <SelectTrigger id='discount-kind' className='w-40'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value='percent'>
                    {t('fees.discounts.percent')}
                  </SelectItem>
                  <SelectItem value='fixed'>
                    {t('fees.discounts.fixed')}
                  </SelectItem>
                </SelectContent>
              </Select>
            </div>
            <div className='grid gap-1'>
              <Label htmlFor='discount-value'>
                {kind === 'percent'
                  ? t('fees.discounts.percentValue')
                  : t('fees.discounts.amountValue')}
              </Label>
              <Input
                id='discount-value'
                className='w-32'
                inputMode='decimal'
                value={value}
                maxLength={20}
                onChange={(e) => setValue(e.target.value)}
              />
              <Problem text={errors.value} />
            </div>
          </div>
          <fieldset className='grid gap-2'>
            <legend className='mb-1 text-sm'>
              {t('fees.discounts.types')}
            </legend>
            <div className='flex flex-wrap gap-x-4 gap-y-2'>
              {setup.types.map((x) => (
                <label key={x.id} className='flex items-center gap-2 text-sm'>
                  <Checkbox
                    checked={types.includes(x.id)}
                    onCheckedChange={(c) =>
                      setTypes((list) =>
                        c === true
                          ? [...list, x.id]
                          : list.filter((id) => id !== x.id)
                      )
                    }
                  />
                  {x.name}
                </label>
              ))}
            </div>
            <Problem text={errors.types} />
          </fieldset>
          <div className='grid gap-1'>
            <Label htmlFor='discount-reason'>{t('fees.account.reason')}</Label>
            <Input
              id='discount-reason'
              value={reason}
              maxLength={255}
              onChange={(e) => setReason(e.target.value)}
            />
            <Problem text={errors.reason ?? errors.year} />
          </div>
          <p className='text-xs text-muted-foreground'>
            {t('fees.discounts.help')}
          </p>
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button type='submit' form='discount-form' disabled={busy}>
            {t('fees.discounts.give')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** The school's rules: sibling discount (owner) and late fees (fee managers). */
export function RulesSection({ setup }: { setup: FeeSetup }) {
  const me = useMe()
  const can = useCan()
  const client = useQueryClient()
  const rules = useQuery({
    queryKey: ['fees', 'rules'],
    queryFn: feesApi.rules,
  })
  const data = rules.data
  if (!data) return null
  const owner = me?.access?.is_owner === true
  const set = (next: FeeRules) => client.setQueryData(['fees', 'rules'], next)

  return (
    <section className='grid gap-4 md:grid-cols-2'>
      <SiblingCard
        rules={data}
        setup={setup}
        editable={owner}
        onSaved={(next) => {
          set(next)
          void client.invalidateQueries({ queryKey: ['fees', 'account'] })
        }}
      />
      <LateFeeCard
        rules={data}
        currency={setup.currency}
        editable={can('fees.manage')}
        onSaved={set}
      />
    </section>
  )
}

function SiblingCard({
  rules,
  setup,
  editable,
  onSaved,
}: {
  rules: FeeRules
  setup: FeeSetup
  editable: boolean
  onSaved: (r: FeeRules) => void
}) {
  const { t } = useTranslation()
  const [second, setSecond] = useState(rules.sibling.second)
  const [third, setThird] = useState(rules.sibling.third)
  const [fourth, setFourth] = useState(rules.sibling.fourth)
  const [types, setTypes] = useState<string[]>(rules.sibling.types)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function save() {
    const bad = [second, third, fourth].some((v) => !PERCENT.test(v.trim()))
    if (bad) {
      setErrors({ second: t('fees.discounts.needPercent') })
      return
    }
    setBusy(true)
    setErrors({})
    try {
      onSaved(
        await feesApi.siblingRule({
          second: second.trim(),
          third: third.trim(),
          fourth: fourth.trim(),
          types,
        })
      )
      toast.success(t('fees.rules.saved'))
    } catch (e) {
      const fields = fieldErrors(e)
      if (fields) setErrors(fields)
      else failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  const places = [
    ['second', second, setSecond],
    ['third', third, setThird],
    ['fourth', fourth, setFourth],
  ] as const

  return (
    <form
      className='grid content-start gap-3 rounded-lg border p-4'
      onSubmit={(e) => {
        e.preventDefault()
        void save()
      }}
    >
      <h3 className='font-medium'>{t('fees.rules.sibling')}</h3>
      <p className='text-sm text-muted-foreground'>
        {t('fees.rules.siblingHelp')}
      </p>
      <div className='flex flex-wrap gap-3'>
        {places.map(([key, value, change]) => (
          <div key={key} className='grid gap-1'>
            <Label htmlFor={`sibling-${key}`}>{t(`fees.rules.${key}`)}</Label>
            <Input
              id={`sibling-${key}`}
              className='w-24'
              inputMode='decimal'
              value={value}
              disabled={!editable}
              onChange={(e) => change(e.target.value)}
            />
          </div>
        ))}
      </div>
      <Problem text={errors.second ?? errors.third ?? errors.fourth} />
      <fieldset className='grid gap-2'>
        <legend className='mb-1 text-sm'>{t('fees.discounts.types')}</legend>
        <div className='flex flex-wrap gap-x-4 gap-y-2'>
          {setup.types.map((x) => (
            <label key={x.id} className='flex items-center gap-2 text-sm'>
              <Checkbox
                checked={types.includes(x.id)}
                disabled={!editable}
                onCheckedChange={(c) =>
                  setTypes((list) =>
                    c === true
                      ? [...list, x.id]
                      : list.filter((id) => id !== x.id)
                  )
                }
              />
              {x.name}
            </label>
          ))}
        </div>
        <Problem text={errors.types} />
      </fieldset>
      {editable ? (
        <Button type='submit' className='w-fit' disabled={busy}>
          {t('fees.rules.saveSibling')}
        </Button>
      ) : (
        <p className='text-xs text-muted-foreground'>
          {t('fees.rules.ownerOnly')}
        </p>
      )}
    </form>
  )
}

function LateFeeCard({
  rules,
  currency,
  editable,
  onSaved,
}: {
  rules: FeeRules
  currency: string
  editable: boolean
  onSaved: (r: FeeRules) => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [kind, setKind] = useState(rules.late_fee.kind)
  const [value, setValue] = useState(rules.late_fee.value ?? '')
  const [grace, setGrace] = useState(String(rules.late_fee.grace_days))
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function save() {
    const problems: Record<string, string> = {}
    const days = Number(grace)
    if (!/^\d{1,3}$/.test(grace.trim()) || days > 365)
      problems.grace_days = t('fees.rules.needDays')
    const amount =
      kind === 'percent'
        ? PERCENT.test(value.trim())
          ? value.trim()
          : null
        : kind === 'fixed'
          ? parseMoney(value, currency)
          : ''
    if (amount === null)
      problems.value =
        kind === 'percent'
          ? t('fees.discounts.needPercent')
          : t('fees.pay.needAmount')
    setErrors(problems)
    if (Object.keys(problems).length > 0) return

    setBusy(true)
    try {
      onSaved(
        await feesApi.lateFeeRule({
          kind,
          value: kind === 'off' ? null : amount,
          grace_days: days,
        })
      )
      toast.success(t('fees.rules.saved'))
    } catch (e) {
      const fields = fieldErrors(e)
      if (fields) setErrors(fields)
      else failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  async function runNow() {
    setBusy(true)
    try {
      const { added } = await feesApi.applyLateFees()
      toast.success(t('fees.rules.lateAdded', { count: added }))
      await client.invalidateQueries({ queryKey: ['fees', 'account'] })
    } catch (e) {
      failed(e, t('app.error'))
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
      <h3 className='font-medium'>{t('fees.rules.late')}</h3>
      <p className='text-sm text-muted-foreground'>
        {t('fees.rules.lateHelp')}
      </p>
      <div className='flex flex-wrap gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='late-kind'>{t('fees.rules.lateKind')}</Label>
          <Select
            value={kind}
            disabled={!editable}
            onValueChange={(v) => setKind(v as typeof kind)}
          >
            <SelectTrigger id='late-kind' className='w-40'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {(['off', 'fixed', 'percent'] as const).map((k) => (
                <SelectItem key={k} value={k}>
                  {t(`fees.rules.lateKinds.${k}`)}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        {kind !== 'off' && (
          <div className='grid gap-1'>
            <Label htmlFor='late-value'>
              {kind === 'percent'
                ? t('fees.discounts.percentValue')
                : t('fees.discounts.amountValue')}
            </Label>
            <Input
              id='late-value'
              className='w-32'
              inputMode='decimal'
              value={value}
              disabled={!editable}
              onChange={(e) => setValue(e.target.value)}
            />
            <Problem text={errors.value} />
          </div>
        )}
        <div className='grid gap-1'>
          <Label htmlFor='late-grace'>{t('fees.rules.grace')}</Label>
          <Input
            id='late-grace'
            className='w-24'
            inputMode='numeric'
            value={grace}
            disabled={!editable}
            onChange={(e) => setGrace(e.target.value)}
          />
          <Problem text={errors.grace_days} />
        </div>
      </div>
      {editable && (
        <div className='flex flex-wrap gap-2'>
          <Button type='submit' disabled={busy}>
            {t('fees.rules.saveLate')}
          </Button>
          {rules.late_fee.kind !== 'off' && (
            <Button
              type='button'
              variant='outline'
              disabled={busy}
              onClick={() => void runNow()}
            >
              {t('fees.rules.lateNow')}
            </Button>
          )}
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
