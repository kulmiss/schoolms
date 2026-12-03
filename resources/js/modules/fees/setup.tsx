import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { formatMoney, parseMoney } from '@/lib/money'
import { moduleOn, useCan, useMe } from '@/lib/session'
import { Alert, AlertDescription } from '@/components/ui/alert'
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
import { type FeeSetup, type FeeType, feesApi, type Instalment } from './api'
import { LockCard } from './credit'
import { RulesSection } from './discounts'
import { ReminderScheduleCard } from './reports'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

export function SetupTab() {
  const { t, i18n } = useTranslation()
  const can = useCan()
  const me = useMe()
  const manage = can('fees.manage')
  const client = useQueryClient()
  const [yearId, setYearId] = useState<string | undefined>(undefined)
  const key = ['fees', 'setup', yearId ?? 'current']
  const setup = useQuery({
    queryKey: key,
    queryFn: () => feesApi.setup(yearId),
  })
  const [editing, setEditing] = useState<{
    class: string
    type: string
  } | null>(null)
  const [busy, setBusy] = useState(false)
  const data = setup.data
  if (!data) return null
  if (!data.year)
    return <p className='text-muted-foreground'>{t('fees.noYears')}</p>

  const year = data.year
  const writable = manage && !year.archived
  const planOf = (cls: string, type: string) =>
    data.plans.find((p) => p.class === cls && p.type === type)

  async function chargeYear() {
    setBusy(true)
    try {
      const { added } = await feesApi.chargeYear(year.id)
      toast.success(t('fees.plans.charged', { added }))
      await client.invalidateQueries({ queryKey: ['fees', 'account'] })
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className='grid gap-6'>
      <div className='grid w-fit gap-1'>
        <Label htmlFor='fees-year'>{t('fees.year')}</Label>
        <Select value={year.id} onValueChange={setYearId}>
          <SelectTrigger id='fees-year' className='w-40'>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {data.years.map((y) => (
              <SelectItem key={y.id} value={y.id}>
                {y.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      {year.archived && (
        <Alert>
          <AlertDescription>{t('fees.archived')}</AlertDescription>
        </Alert>
      )}
      <FeeTypes types={data.types} manage={manage} />
      <section className='grid gap-3'>
        <div>
          <h2 className='font-medium'>{t('fees.plans.title')}</h2>
          <p className='text-sm text-muted-foreground'>
            {t('fees.plans.help')}
          </p>
        </div>
        {data.types.length > 0 && data.classes.length > 0 && (
          <div className='overflow-x-auto rounded-md border'>
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{t('fees.plans.class')}</TableHead>
                  {data.types.map((type) => (
                    <TableHead key={type.id}>{type.name}</TableHead>
                  ))}
                </TableRow>
              </TableHeader>
              <TableBody>
                {data.classes.map((cls) => (
                  <TableRow key={cls.id}>
                    <TableCell className='font-medium'>{cls.name}</TableCell>
                    {data.types.map((type) => {
                      const plan = planOf(cls.id, type.id)
                      const label = plan
                        ? t('fees.plans.total', {
                            amount: formatMoney(
                              plan.total,
                              data.currency,
                              i18n.language
                            ),
                          })
                        : t('fees.plans.none')
                      return (
                        <TableCell key={type.id}>
                          {writable ? (
                            <Button
                              size='sm'
                              variant={plan ? 'outline' : 'ghost'}
                              aria-label={t('fees.plans.editFor', {
                                class: cls.name,
                                type: type.name,
                              })}
                              onClick={() =>
                                setEditing({ class: cls.id, type: type.id })
                              }
                            >
                              {label}
                            </Button>
                          ) : (
                            <span
                              className={
                                plan ? '' : 'text-sm text-muted-foreground'
                              }
                            >
                              {label}
                            </span>
                          )}
                        </TableCell>
                      )
                    })}
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        )}
        {writable && (
          <div className='grid gap-1'>
            <Button
              variant='outline'
              className='w-fit'
              disabled={busy}
              onClick={() => void chargeYear()}
            >
              {t('fees.plans.chargeYear')}
            </Button>
            <p className='text-xs text-muted-foreground'>
              {t('fees.plans.chargeYearHelp')}
            </p>
          </div>
        )}
      </section>
      {moduleOn(me, 'fees.discounts') && <RulesSection setup={data} />}
      <section className='grid gap-4 md:grid-cols-2'>
        <LockCard currency={data.currency} />
        <ReminderScheduleCard />
      </section>
      {editing && (
        <PlanDialog
          setup={data}
          cls={editing.class}
          type={editing.type}
          onClose={() => setEditing(null)}
          onSaved={(next) => {
            client.setQueryData(key, next)
            void client.invalidateQueries({ queryKey: ['fees', 'account'] })
          }}
        />
      )}
    </div>
  )
}

function FeeTypes({ types, manage }: { types: FeeType[]; manage: boolean }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [editing, setEditing] = useState<FeeType | 'new' | null>(null)
  const [removing, setRemoving] = useState<FeeType | null>(null)
  const [busy, setBusy] = useState(false)

  async function remove() {
    if (!removing) return
    setBusy(true)
    try {
      await feesApi.removeType(removing.id)
      toast.success(t('fees.types.deleted'))
      setRemoving(null)
      await client.invalidateQueries({ queryKey: ['fees', 'setup'] })
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className='grid gap-3'>
      <div>
        <h2 className='font-medium'>{t('fees.types.title')}</h2>
        <p className='text-sm text-muted-foreground'>{t('fees.types.help')}</p>
      </div>
      {types.length === 0 ? (
        <p className='text-sm text-muted-foreground'>{t('fees.types.none')}</p>
      ) : (
        <ul className='flex flex-wrap gap-2'>
          {types.map((type) => (
            <li
              key={type.id}
              className='flex items-center gap-2 rounded-md border px-3 py-1.5 text-sm'
            >
              <span className='font-medium'>{type.name}</span>
              <span className='text-muted-foreground'>{type.code}</span>
              {manage && (
                <>
                  <Button
                    size='sm'
                    variant='ghost'
                    className='h-7 px-2'
                    aria-label={t('fees.types.edit', { name: type.name })}
                    onClick={() => setEditing(type)}
                  >
                    {t('app.edit')}
                  </Button>
                  <Button
                    size='sm'
                    variant='ghost'
                    className='h-7 px-2'
                    aria-label={t('fees.types.delete', { name: type.name })}
                    onClick={() => setRemoving(type)}
                  >
                    {t('app.delete')}
                  </Button>
                </>
              )}
            </li>
          ))}
        </ul>
      )}
      {manage && (
        <Button
          variant='outline'
          className='w-fit'
          onClick={() => setEditing('new')}
        >
          {t('fees.types.add')}
        </Button>
      )}
      {editing !== null && (
        <TypeDialog
          type={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
        />
      )}
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(o) => !o && setRemoving(null)}
        title={t('fees.types.delete', { name: removing?.name })}
        desc={t('fees.types.deleteHelp', { name: removing?.name })}
        confirmText={t('app.delete')}
        destructive
        isLoading={busy}
        handleConfirm={() => void remove()}
      />
    </section>
  )
}

function TypeDialog({
  type,
  onClose,
}: {
  type: FeeType | null
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [name, setName] = useState(type?.name ?? '')
  const [code, setCode] = useState(type?.code ?? '')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function save() {
    setBusy(true)
    setErrors({})
    try {
      if (type) await feesApi.updateType(type.id, { name, code })
      else await feesApi.addType({ name, code })
      toast.success(t('fees.types.saved'))
      await client.invalidateQueries({ queryKey: ['fees', 'setup'] })
      onClose()
    } catch (e) {
      if (e instanceof ApiError && Object.keys(e.errors).length > 0)
        setErrors({
          name: e.firstError('name') ?? '',
          code: e.firstError('code') ?? '',
        })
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
            {type
              ? t('fees.types.edit', { name: type.name })
              : t('fees.types.add')}
          </DialogTitle>
        </DialogHeader>
        <form
          id='fee-type-form'
          className='grid gap-3'
          onSubmit={(e) => {
            e.preventDefault()
            void save()
          }}
        >
          <div className='grid gap-1'>
            <Label htmlFor='fee-type-name'>{t('fees.types.name')}</Label>
            <Input
              id='fee-type-name'
              value={name}
              maxLength={60}
              onChange={(e) => setName(e.target.value)}
            />
            {errors.name && (
              <p className='text-sm text-destructive'>{errors.name}</p>
            )}
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='fee-type-code'>{t('fees.types.code')}</Label>
            <Input
              id='fee-type-code'
              value={code}
              maxLength={12}
              className='w-32 uppercase'
              onChange={(e) => setCode(e.target.value)}
            />
            {errors.code && (
              <p className='text-sm text-destructive'>{errors.code}</p>
            )}
          </div>
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button type='submit' form='fee-type-form' disabled={busy}>
            {t('app.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

type Line = Instalment & { key: number }

let nextKey = 1

function PlanDialog({
  setup,
  cls,
  type,
  onClose,
  onSaved,
}: {
  setup: FeeSetup
  cls: string
  type: string
  onClose: () => void
  onSaved: (next: FeeSetup) => void
}) {
  const { t } = useTranslation()
  const plan = setup.plans.find((p) => p.class === cls && p.type === type)
  const className = setup.classes.find((c) => c.id === cls)?.name ?? ''
  const typeName = setup.types.find((x) => x.id === type)?.name ?? ''
  const [lines, setLines] = useState<Line[]>(() =>
    (plan?.instalments ?? []).map((i) => ({ ...i, key: nextKey++ }))
  )
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const others = setup.plans.filter((p) => p.type === type && p.class !== cls)

  const change = (key: number, patch: Partial<Instalment>) =>
    setLines((all) => all.map((l) => (l.key === key ? { ...l, ...patch } : l)))

  async function save() {
    const problems: Record<string, string> = {}
    lines.forEach((l, i) => {
      if (l.name.trim() === '')
        problems[`instalments.${i}.name`] = t('fees.plans.needName')
      if (parseMoney(l.amount, setup.currency) === null)
        problems[`instalments.${i}.amount`] = t('fees.plans.needAmount', {
          example: parseMoney('1500', setup.currency),
        })
      if (l.due_on === '')
        problems[`instalments.${i}.due_on`] = t('fees.plans.needDate')
    })
    setErrors(problems)
    if (Object.keys(problems).length > 0) return

    setBusy(true)
    try {
      const next = await feesApi.savePlan({
        year: setup.year!.id,
        class: cls,
        type,
        instalments: lines.map((l) => ({
          id: l.id,
          name: l.name.trim(),
          amount: parseMoney(l.amount, setup.currency)!,
          due_on: l.due_on,
        })),
      })
      toast.success(t('fees.plans.saved', { added: next.added }))
      if (next.kept > 0) toast.info(t('fees.plans.kept', { count: next.kept }))
      onSaved(next)
      onClose()
    } catch (e) {
      if (e instanceof ApiError && Object.keys(e.errors).length > 0) {
        setErrors(
          Object.fromEntries(
            Object.entries(e.errors).map(([k, m]) => [k, m[0] ?? ''])
          )
        )
      } else failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  const general = errors.instalments ?? errors.year ?? errors.amount

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-3xl'>
        <DialogHeader>
          <DialogTitle>
            {t('fees.plans.edit', { class: className, type: typeName })}
          </DialogTitle>
        </DialogHeader>
        {lines.length === 0 && others.length > 0 && (
          <div className='grid gap-1'>
            <Label htmlFor='plan-copy'>{t('fees.plans.copyFrom')}</Label>
            <Select
              onValueChange={(id) =>
                setLines(
                  (others.find((p) => p.id === id)?.instalments ?? []).map(
                    (i) => ({ ...i, id: null, key: nextKey++ })
                  )
                )
              }
            >
              <SelectTrigger id='plan-copy' className='w-56'>
                <SelectValue placeholder={t('fees.plans.copyFromHelp')} />
              </SelectTrigger>
              <SelectContent>
                {others.map((p) => (
                  <SelectItem key={p.id} value={p.id}>
                    {setup.classes.find((c) => c.id === p.class)?.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        )}
        <form
          id='plan-form'
          className='grid gap-3'
          onSubmit={(e) => {
            e.preventDefault()
            void save()
          }}
        >
          {lines.length === 0 && (
            <p className='text-sm text-muted-foreground'>
              {t('fees.plans.empty')}
            </p>
          )}
          {lines.map((l, i) => (
            <fieldset
              key={l.key}
              className='grid gap-2 rounded-md border p-3 sm:grid-cols-[1fr_9rem_auto_auto] sm:items-start'
            >
              <legend className='sr-only'>
                {t('fees.plans.part')} {i + 1}
              </legend>
              <div className='grid gap-1'>
                <Input
                  aria-label={t('fees.plans.partName', { n: i + 1 })}
                  value={l.name}
                  maxLength={60}
                  onChange={(e) => change(l.key, { name: e.target.value })}
                />
                <FieldError text={errors[`instalments.${i}.name`]} />
              </div>
              <div className='grid gap-1'>
                <Input
                  aria-label={t('fees.plans.amountOf', { n: i + 1 })}
                  inputMode='decimal'
                  value={l.amount}
                  maxLength={20}
                  onChange={(e) => change(l.key, { amount: e.target.value })}
                />
                <FieldError text={errors[`instalments.${i}.amount`]} />
              </div>
              <div className='grid gap-1'>
                <SchoolDateField
                  id={`plan-due-${l.key}`}
                  value={l.due_on}
                  onChange={(v) => change(l.key, { due_on: v })}
                  invalid={errors[`instalments.${i}.due_on`] !== undefined}
                />
                <FieldError text={errors[`instalments.${i}.due_on`]} />
              </div>
              <Button
                type='button'
                variant='ghost'
                aria-label={t('fees.plans.removePart', { n: i + 1 })}
                onClick={() =>
                  setLines((all) => all.filter((x) => x.key !== l.key))
                }
              >
                <X className='size-4' />
              </Button>
            </fieldset>
          ))}
          <Button
            type='button'
            variant='outline'
            className='w-fit'
            onClick={() =>
              setLines((all) => [
                ...all,
                {
                  key: nextKey++,
                  id: null,
                  name: '',
                  amount: '',
                  due_on: '',
                },
              ])
            }
          >
            {t('fees.plans.addPart')}
          </Button>
          {general && (
            <p className='text-sm text-destructive' role='alert'>
              {general}
            </p>
          )}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button type='submit' form='plan-form' disabled={busy}>
            {t('app.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function FieldError({ text }: { text?: string }) {
  if (!text) return null
  return (
    <p className='text-sm text-destructive' role='alert'>
      {text}
    </p>
  )
}
