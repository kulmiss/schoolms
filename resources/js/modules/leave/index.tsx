import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Textarea } from '@/components/ui/textarea'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { SchoolDateField } from '@/components/school-date-field'
import {
  type LeaveRow,
  type LeaveStatus,
  type LeaveType,
  leaveApi,
} from './api'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** Staff leave: my balances and requests; approvers decide and keep the types (D157–D158). */
export function LeavePage() {
  const { t } = useTranslation()
  const [year, setYear] = useState<string | undefined>(undefined)
  const [asking, setAsking] = useState(false)
  const mine = useQuery({
    queryKey: ['leave', 'mine', year],
    queryFn: () => leaveApi.mine(year),
  }).data

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <div className='flex flex-wrap items-start justify-between gap-3'>
          <PageTitle
            title={t('leave.title')}
            description={t('leave.description')}
          />
          <Button onClick={() => setAsking(true)}>
            <Plus aria-hidden /> {t('leave.ask')}
          </Button>
        </div>
        <Tabs defaultValue='mine' className='gap-4'>
          <TabsList className='max-w-full justify-start overflow-x-auto'>
            <TabsTrigger value='mine'>{t('leave.tabs.mine')}</TabsTrigger>
            {mine?.can_approve && (
              <>
                <TabsTrigger value='approve'>
                  {t('leave.tabs.approve')}
                </TabsTrigger>
                <TabsTrigger value='types'>{t('leave.tabs.types')}</TabsTrigger>
              </>
            )}
          </TabsList>
          <TabsContent value='mine'>
            {mine && (
              <div className='grid gap-4'>
                {mine.years.length > 1 && (
                  <div className='grid w-fit gap-2'>
                    <Label htmlFor='leave-year'>{t('leave.year')}</Label>
                    <Select value={mine.year?.id ?? ''} onValueChange={setYear}>
                      <SelectTrigger id='leave-year' className='w-44'>
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        {mine.years.map((y) => (
                          <SelectItem key={y.id} value={y.id}>
                            {y.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                )}
                <ul
                  className='grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3'
                  aria-label={t('leave.year')}
                >
                  {mine.balances.map((b) => (
                    <li
                      key={b.type}
                      className='grid min-w-0 gap-1 rounded-lg border p-3'
                    >
                      <span className='flex flex-wrap items-center justify-between gap-2'>
                        <span className='font-medium [overflow-wrap:anywhere]'>
                          {b.type}
                        </span>
                        <Badge variant={b.paid ? 'secondary' : 'outline'}>
                          {b.paid
                            ? t('leave.balance.paid')
                            : t('leave.balance.unpaid')}
                        </Badge>
                      </span>
                      <span className='text-lg font-semibold tabular-nums'>
                        {b.allowed === null
                          ? t('leave.balance.noLimit')
                          : t('leave.balance.left', {
                              left: b.left,
                              allowed: b.allowed,
                            })}
                      </span>
                      <span className='text-sm text-muted-foreground'>
                        {t('leave.balance.taken', {
                          taken: b.taken,
                          waiting: b.waiting,
                        })}
                      </span>
                    </li>
                  ))}
                </ul>
                <Requests
                  rows={mine.requests}
                  empty={t('leave.none')}
                  label={t('leave.tabs.mine')}
                />
              </div>
            )}
          </TabsContent>
          {mine?.can_approve && (
            <>
              <TabsContent value='approve'>
                <ApproveTab />
              </TabsContent>
              <TabsContent value='types'>
                <TypesTab />
              </TabsContent>
            </>
          )}
        </Tabs>
        {asking && mine && (
          <AskDialog types={mine.types} onClose={() => setAsking(false)} />
        )}
      </Main>
    </>
  )
}

function Requests({
  rows,
  empty,
  approver = false,
  label,
}: {
  rows: LeaveRow[]
  empty: string
  approver?: boolean
  label: string
}) {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const [cancelling, setCancelling] = useState<string | null>(null)
  const [deciding, setDeciding] = useState<LeaveRow | null>(null)

  if (rows.length === 0) return <p className='text-muted-foreground'>{empty}</p>

  return (
    <>
      <ul className='grid gap-3' aria-label={label}>
        {rows.map((r) => (
          <li key={r.id} className='grid min-w-0 gap-1 rounded-lg border p-3'>
            <div className='flex flex-wrap items-start justify-between gap-2'>
              <p className='font-medium [overflow-wrap:anywhere]'>
                {[r.name, r.type].filter(Boolean).join(' · ')}
              </p>
              <Badge
                variant={r.status === 'approved' ? 'default' : 'secondary'}
              >
                {t(`leave.status.${r.status}`)}
              </Badge>
            </div>
            <p className='text-sm'>
              {t('leave.range', {
                from: dates.day(r.starts_on),
                to: dates.day(r.ends_on),
              })}{' '}
              · {t('leave.days', { count: r.days })}
            </p>
            {r.reason && (
              <p className='text-sm [overflow-wrap:anywhere] text-muted-foreground'>
                {r.reason}
              </p>
            )}
            {approver && r.status === 'pending' && r.left != null && (
              <p className='text-xs text-muted-foreground'>
                {t('leave.leftAfter', { left: r.left })}
              </p>
            )}
            {(r.decided_by || r.decision_note) && (
              <p className='text-xs [overflow-wrap:anywhere] text-muted-foreground'>
                {[
                  r.decided_by
                    ? t('leave.decidedBy', { name: r.decided_by })
                    : null,
                  r.decision_note,
                ]
                  .filter(Boolean)
                  .join(' · ')}
              </p>
            )}
            <div className='flex flex-wrap gap-2'>
              {approver && r.status === 'pending' && !r.own && (
                <Button size='sm' onClick={() => setDeciding(r)}>
                  {t('leave.approve')} / {t('leave.refuse')}
                </Button>
              )}
              {((r.own && r.status === 'pending') ||
                (approver && !r.own && r.status === 'approved')) && (
                <Button
                  size='sm'
                  variant='outline'
                  onClick={() => setCancelling(r.id)}
                >
                  {t('leave.cancel')}
                </Button>
              )}
            </div>
          </li>
        ))}
      </ul>
      <ConfirmDialog
        open={cancelling !== null}
        onOpenChange={(o) => !o && setCancelling(null)}
        title={t('leave.cancelTitle')}
        desc={t('leave.cancelDesc')}
        destructive
        confirmText={t('leave.cancelConfirm')}
        handleConfirm={() => {
          if (!cancelling) return
          leaveApi
            .cancel(cancelling)
            .then(() => {
              setCancelling(null)
              void client.invalidateQueries({ queryKey: ['leave'] })
            })
            .catch((err: unknown) => {
              setCancelling(null)
              failed(err, t('app.error'))
            })
        }}
      />
      {deciding && (
        <DecideDialog row={deciding} onClose={() => setDeciding(null)} />
      )}
    </>
  )
}

function ApproveTab() {
  const { t } = useTranslation()
  const [status, setStatus] = useState<LeaveStatus | 'all'>('pending')
  const rows = useQuery({
    queryKey: ['leave', 'requests', status],
    queryFn: () => leaveApi.requests(status),
  }).data?.data

  return (
    <div className='grid gap-3'>
      <div
        className='flex flex-wrap gap-2'
        role='group'
        aria-label={t('leave.tabs.approve')}
      >
        {(['pending', 'approved', 'all'] as const).map((s) => (
          <Button
            key={s}
            size='sm'
            variant={status === s ? 'default' : 'outline'}
            aria-pressed={status === s}
            onClick={() => setStatus(s)}
          >
            {t(`leave.filter.${s}`)}
          </Button>
        ))}
      </div>
      {rows && (
        <Requests
          rows={rows}
          empty={t('leave.nothingToDecide')}
          label={t('leave.tabs.approve')}
          approver
        />
      )}
    </div>
  )
}

function DecideDialog({
  row,
  onClose,
}: {
  row: LeaveRow
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [note, setNote] = useState('')
  const [busy, setBusy] = useState(false)
  const decide = async (approve: boolean) => {
    setBusy(true)
    try {
      await leaveApi.decide(row.id, approve, note.trim())
      void client.invalidateQueries({ queryKey: ['leave'] })
      onClose()
    } catch (err) {
      failed(err, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='sm:max-w-md'>
        <DialogHeader>
          <DialogTitle>
            {t('leave.decideTitle', { name: row.name ?? '' })}
          </DialogTitle>
        </DialogHeader>
        <div className='grid gap-2'>
          <Label htmlFor='leave-note'>{t('leave.note')}</Label>
          <Textarea
            id='leave-note'
            value={note}
            maxLength={1000}
            rows={3}
            onChange={(e) => setNote(e.target.value)}
          />
        </div>
        <DialogFooter>
          <Button
            variant='outline'
            disabled={busy}
            onClick={() => void decide(false)}
          >
            {t('leave.refuse')}
          </Button>
          <Button disabled={busy} onClick={() => void decide(true)}>
            {t('leave.approve')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function AskDialog({
  types,
  onClose,
}: {
  types: LeaveType[]
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [type, setType] = useState('')
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [reason, setReason] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const send = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    if (type === '' || from === '' || to === '')
      return setError(t('leave.form.needAll'))
    setBusy(true)
    try {
      const made = await leaveApi.ask({
        type,
        starts_on: from,
        ends_on: to,
        reason: reason.trim(),
      })
      toast.success(t('leave.form.sent', { count: made.days }))
      void client.invalidateQueries({ queryKey: ['leave'] })
      onClose()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-md'>
        <DialogHeader>
          <DialogTitle>{t('leave.ask')}</DialogTitle>
        </DialogHeader>
        <form
          id='leave-form'
          className='grid gap-4'
          onSubmit={(e) => void send(e)}
        >
          <div className='grid gap-2'>
            <Label htmlFor='leave-type'>{t('leave.form.type')}</Label>
            <Select value={type} onValueChange={setType}>
              <SelectTrigger id='leave-type' className='w-full'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {types.map((x) => (
                  <SelectItem key={x.id} value={x.id}>
                    {x.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='leave-from'>{t('leave.form.from')}</Label>
            <SchoolDateField id='leave-from' value={from} onChange={setFrom} />
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='leave-to'>{t('leave.form.to')}</Label>
            <SchoolDateField id='leave-to' value={to} onChange={setTo} />
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='leave-reason'>{t('leave.form.reason')}</Label>
            <Textarea
              id='leave-reason'
              value={reason}
              maxLength={1000}
              rows={2}
              onChange={(e) => setReason(e.target.value)}
            />
          </div>
          {error && (
            <p role='alert' className='text-sm text-destructive'>
              {error}
            </p>
          )}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('leave.form.cancel')}
          </Button>
          <Button type='submit' form='leave-form' disabled={busy}>
            {t('leave.form.send')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function TypesTab() {
  const { t } = useTranslation()
  const list = useQuery({
    queryKey: ['leave', 'types'],
    queryFn: leaveApi.types,
  }).data?.data
  const [editing, setEditing] = useState<LeaveType | 'new' | null>(null)

  return (
    <div className='grid max-w-2xl gap-3'>
      <ul className='grid gap-2' aria-label={t('leave.tabs.types')}>
        {list?.map((x) => (
          <li
            key={x.id}
            className='flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2'
          >
            <span className='min-w-0 [overflow-wrap:anywhere]'>
              {x.name} ·{' '}
              {x.days_per_year === null
                ? t('leave.balance.noLimit')
                : t('leave.days', { count: x.days_per_year })}{' '}
              · {x.paid ? t('leave.balance.paid') : t('leave.balance.unpaid')}
              {!x.active && (
                <Badge variant='secondary' className='ms-2'>
                  {t('leave.types.hidden')}
                </Badge>
              )}
            </span>
            <Button size='sm' variant='outline' onClick={() => setEditing(x)}>
              <Pencil aria-hidden /> {t('leave.types.edit')}
            </Button>
          </li>
        ))}
      </ul>
      <Button
        variant='outline'
        className='w-fit'
        onClick={() => setEditing('new')}
      >
        <Plus aria-hidden /> {t('leave.types.add')}
      </Button>
      {editing && (
        <TypeDialog
          type={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
        />
      )}
    </div>
  )
}

function TypeDialog({
  type,
  onClose,
}: {
  type: LeaveType | null
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [name, setName] = useState(type?.name ?? '')
  const [days, setDays] = useState(
    type?.days_per_year == null ? '' : String(type.days_per_year)
  )
  const [paid, setPaid] = useState(type?.paid ?? true)
  const [active, setActive] = useState(type?.active ?? true)
  const [error, setError] = useState<string | null>(null)

  const save = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    const body = {
      name: name.trim(),
      days_per_year: days === '' ? null : Number(days),
      paid,
    }
    try {
      if (type) await leaveApi.saveType(type.id, { ...body, active })
      else await leaveApi.addType(body)
      void client.invalidateQueries({ queryKey: ['leave'] })
      onClose()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='sm:max-w-md'>
        <DialogHeader>
          <DialogTitle>{type ? type.name : t('leave.types.add')}</DialogTitle>
        </DialogHeader>
        <form
          id='leave-type-form'
          className='grid gap-4'
          onSubmit={(e) => void save(e)}
        >
          <div className='grid gap-2'>
            <Label htmlFor='type-name'>{t('leave.types.name')}</Label>
            <Input
              id='type-name'
              value={name}
              maxLength={60}
              onChange={(e) => setName(e.target.value)}
            />
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='type-days'>{t('leave.types.days')}</Label>
            <Input
              id='type-days'
              inputMode='numeric'
              value={days}
              onChange={(e) =>
                setDays(e.target.value.replace(/\D/g, '').slice(0, 3))
              }
            />
          </div>
          <label className='flex items-center gap-2 text-sm'>
            <Checkbox
              checked={paid}
              onCheckedChange={(c) => setPaid(c === true)}
            />
            {t('leave.types.paid')}
          </label>
          {type && (
            <label className='flex items-center gap-2 text-sm'>
              <Checkbox
                checked={active}
                onCheckedChange={(c) => setActive(c === true)}
              />
              {t('leave.types.active')}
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
            {t('leave.form.cancel')}
          </Button>
          <Button
            type='submit'
            form='leave-type-form'
            disabled={name.trim() === ''}
          >
            {t('leave.types.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
