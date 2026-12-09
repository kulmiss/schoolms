import { useCallback, useEffect, useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useCan } from '@/lib/session'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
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
import {
  examsApi,
  type Promotion,
  type PromotionDecision,
  type PromotionItem,
  type Setup,
} from './api'

const DECISIONS: PromotionDecision[] = ['promote', 'repeat', 'finish', 'leave']

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** Year-end promotion (D81): prepare the list, review, save, then move to the new year. */
export function PromotionTab({ setup }: { setup: Setup }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const years = setup.years
  const first =
    years.find((y) => y.is_current) ?? years.find((y) => !y.archived)
  const [from, setFrom] = useState(first?.id ?? '')
  const key = ['exams', 'promotion', from]
  const query = useQuery({
    queryKey: key,
    queryFn: () => examsApi.promotion(from),
    enabled: from !== '',
  })
  const set = useCallback(
    (data: Promotion) =>
      client.setQueryData(['exams', 'promotion', from], data),
    [client, from]
  )

  if (years.length === 0)
    return <p className='text-muted-foreground'>{t('exams.noYears')}</p>

  return (
    <div className='grid gap-4'>
      <p className='text-sm text-muted-foreground'>
        {t('exams.promotion.help')}
      </p>
      <div className='grid w-fit gap-1'>
        <Label htmlFor='promotion-from'>{t('exams.promotion.from')}</Label>
        <Select value={from} onValueChange={setFrom}>
          <SelectTrigger id='promotion-from' className='w-40'>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {years.map((y) => (
              <SelectItem key={y.id} value={y.id}>
                {y.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      {query.data &&
        (query.data.run === null ? (
          <StartCard data={query.data} onDone={set} />
        ) : query.data.run.status === 'preparing' ? (
          <Preparing data={query.data} onChange={set} />
        ) : query.data.run.status === 'draft' ? (
          <Review data={query.data} onChange={set} />
        ) : (
          <Finished data={query.data} />
        ))}
    </div>
  )
}

/** Makes the list class by class, asking the server again until it is ready. */
function Preparing({
  data,
  onChange,
}: {
  data: Promotion
  onChange: (d: Promotion) => void
}) {
  const { t } = useTranslation()
  const run = data.run!
  const [failedOnce, setFailedOnce] = useState(false)

  useEffect(() => {
    let stop = false
    examsApi
      .preparePromotion(run.id)
      .then((next) => {
        if (!stop) onChange(next)
      })
      .catch((e: unknown) => {
        if (stop) return
        setFailedOnce(true)
        failed(e, t('app.error'))
      })
    return () => {
      stop = true
    }
    // One round per answer: each new answer (more students done) starts the next round.
  }, [run.id, run.progress?.done, onChange, t])

  const done = run.progress?.done ?? 0
  const total = run.progress?.total ?? null
  const percent = total ? Math.round((done / total) * 100) : 0

  return (
    <div className='grid max-w-xl gap-3 rounded-lg border p-4'>
      <p className='font-medium'>{t('exams.promotion.preparing')}</p>
      <div
        role='progressbar'
        aria-label={t('exams.promotion.preparing')}
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={percent}
        className='h-2 overflow-hidden rounded-full bg-muted'
      >
        <div className='h-full bg-primary' style={{ width: `${percent}%` }} />
      </div>
      <p className='text-sm text-muted-foreground'>
        {total === null
          ? t('exams.promotion.preparingCount', { done })
          : t('exams.promotion.preparingOf', { done, total })}
      </p>
      {failedOnce && (
        <Button
          variant='outline'
          className='w-fit'
          onClick={() => {
            setFailedOnce(false)
            void examsApi
              .preparePromotion(run.id)
              .then(onChange, (e: unknown) => {
                setFailedOnce(true)
                failed(e, t('app.error'))
              })
          }}
        >
          {t('exams.promotion.tryAgain')}
        </Button>
      )}
    </div>
  )
}

function StartCard({
  data,
  onDone,
}: {
  data: Promotion
  onDone: (d: Promotion) => void
}) {
  const { t } = useTranslation()
  const [to, setTo] = useState(data.years[0]?.id ?? '')
  const [busy, setBusy] = useState(false)
  const [must, setMust] = useState<string[]>(data.rules.must_pass)
  const client = useQueryClient()

  async function saveMust(next: string[]) {
    setMust(next)
    try {
      await examsApi.saveRules({ must_pass: next })
      await client.invalidateQueries({ queryKey: ['exams', 'setup'] })
    } catch (e) {
      setMust(must)
      failed(e, t('app.error'))
    }
  }

  async function start() {
    setBusy(true)
    try {
      onDone(await examsApi.startPromotion(data.from.id, to))
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className='grid max-w-2xl gap-4 rounded-lg border p-4'>
      <p className='text-sm'>
        {t('exams.promotion.rules', {
          pass: data.rules.pass_mark,
          max:
            data.rules.max_failed === null
              ? t('exams.promotion.anyFailed')
              : data.rules.max_failed,
        })}
      </p>
      <fieldset className='grid gap-2'>
        <legend className='mb-1 text-sm font-medium'>
          {t('exams.promotion.mustPass')}
        </legend>
        <div className='flex flex-wrap gap-x-4 gap-y-2'>
          {data.subjects.map((s) => (
            <label key={s.id} className='flex items-center gap-2 text-sm'>
              <Checkbox
                checked={must.includes(s.id)}
                onCheckedChange={(c) =>
                  void saveMust(
                    c === true
                      ? [...must, s.id]
                      : must.filter((id) => id !== s.id)
                  )
                }
              />
              {s.name}
            </label>
          ))}
        </div>
      </fieldset>
      {data.unpublished_exams > 0 && (
        <Alert>
          <AlertDescription>
            {t('exams.promotion.unpublished', {
              count: data.unpublished_exams,
            })}
          </AlertDescription>
        </Alert>
      )}
      {data.years.length === 0 ? (
        <Alert>
          <AlertDescription>{t('exams.promotion.noNextYear')}</AlertDescription>
        </Alert>
      ) : (
        <div className='flex flex-wrap items-end gap-3'>
          <div className='grid gap-1'>
            <Label htmlFor='promotion-to'>{t('exams.promotion.to')}</Label>
            <Select value={to} onValueChange={setTo}>
              <SelectTrigger id='promotion-to' className='w-40'>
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
          <Button onClick={() => void start()} disabled={busy || to === ''}>
            {t('exams.promotion.start')}
          </Button>
        </div>
      )}
    </div>
  )
}

function Review({
  data,
  onChange,
}: {
  data: Promotion
  onChange: (d: Promotion) => void
}) {
  const { t } = useTranslation()
  const run = data.run!
  const fromSections = useMemo(() => {
    const seen = new Map<string, string>()
    for (const i of run.items)
      if (i.from_section.id) seen.set(i.from_section.id, i.from_section.label)
    return [...seen.entries()]
  }, [run.items])
  const [section, setSection] = useState(fromSections[0]?.[0] ?? '')
  const [picked, setPicked] = useState<string[]>([])
  const [busy, setBusy] = useState(false)
  const [confirm, setConfirm] = useState<'apply' | 'drop' | null>(null)
  const [filter, setFilter] = useState('')
  const rows = run.items.filter(
    (i) =>
      i.from_section.id === section &&
      i.student.name.toLowerCase().includes(filter.trim().toLowerCase())
  )
  const totals = DECISIONS.map(
    (d) => [d, run.items.filter((i) => i.decision === d).length] as const
  )
  const over = run.fill.filter(
    (f) => f.capacity !== null && f.planned > f.capacity
  )

  async function decide(items: PromotionItem[], decision: PromotionDecision) {
    // Each student's own default section (same for everyone in one section).
    const groups = new Map<string | null, string[]>()
    for (const i of items) {
      const target =
        decision === 'promote' || decision === 'repeat'
          ? i.defaults[decision]
          : null
      groups.set(target, [...(groups.get(target) ?? []), i.id])
    }
    if ((decision === 'promote' || decision === 'repeat') && groups.has(null)) {
      toast.error(t('exams.promotion.noNextClass'))
      return
    }
    await send(async () => {
      let last: Promotion | undefined
      for (const [target, ids] of groups)
        last = await examsApi.decidePromotion(run.id, ids, decision, target)
      return last
    })
  }

  async function send(call: () => Promise<Promotion | undefined>) {
    setBusy(true)
    try {
      const next = await call()
      if (next) onChange(next)
      setPicked([])
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  async function apply() {
    setBusy(true)
    try {
      const next = await examsApi.applyPromotion(run.id)
      setConfirm(null)
      onChange(next)
      toast.success(t('exams.promotion.saved'))
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  async function drop() {
    setBusy(true)
    try {
      await examsApi.dropPromotion(run.id)
      setConfirm(null)
      onChange({ ...data, run: null })
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  const pickedItems = rows.filter((r) => picked.includes(r.id))
  const allPicked = rows.length > 0 && pickedItems.length === rows.length

  return (
    <div className='grid gap-4'>
      <div className='flex flex-wrap gap-2'>
        <Badge variant='secondary'>
          {data.from.name} → {run.to?.name}
        </Badge>
        {totals.map(([d, n]) => (
          <Badge key={d} variant='outline'>
            {t(`exams.promotion.decision.${d}`)}: {n}
          </Badge>
        ))}
      </div>
      {data.unpublished_exams > 0 && (
        <Alert>
          <AlertDescription>
            {t('exams.promotion.unpublished', {
              count: data.unpublished_exams,
            })}
          </AlertDescription>
        </Alert>
      )}
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='promotion-section'>
            {t('exams.results.section')}
          </Label>
          <Select
            value={section}
            onValueChange={(v) => {
              setSection(v)
              setPicked([])
            }}
          >
            <SelectTrigger id='promotion-section' className='w-44'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {fromSections.map(([id, label]) => (
                <SelectItem key={id} value={id}>
                  {label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='promotion-find'>{t('exams.promotion.find')}</Label>
          <Input
            id='promotion-find'
            className='w-44'
            value={filter}
            onChange={(e) => setFilter(e.target.value)}
          />
        </div>
        {pickedItems.length > 0 && (
          <div
            className='flex flex-wrap items-center gap-2'
            role='group'
            aria-label={t('exams.promotion.forPicked', {
              count: pickedItems.length,
            })}
          >
            <span className='text-sm'>
              {t('exams.promotion.forPicked', { count: pickedItems.length })}
            </span>
            {DECISIONS.map((d) => (
              <Button
                key={d}
                size='sm'
                variant='outline'
                disabled={busy}
                onClick={() => void decide(pickedItems, d)}
              >
                {t(`exams.promotion.decision.${d}`)}
              </Button>
            ))}
          </div>
        )}
      </div>
      <div className='overflow-x-auto rounded-md border'>
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead className='w-8'>
                <Checkbox
                  aria-label={t('exams.promotion.pickAll')}
                  checked={allPicked}
                  onCheckedChange={(c) =>
                    setPicked(c === true ? rows.map((r) => r.id) : [])
                  }
                />
              </TableHead>
              <TableHead>{t('exams.promotion.student')}</TableHead>
              <TableHead className='text-end'>
                {t('exams.promotion.average')}
              </TableHead>
              <TableHead className='text-end'>
                {t('exams.promotion.failed')}
              </TableHead>
              <TableHead>{t('exams.promotion.suggestion')}</TableHead>
              <TableHead>{t('exams.promotion.decisionLabel')}</TableHead>
              <TableHead>{t('exams.promotion.newSection')}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((i) => (
              <ItemRow
                key={i.id}
                item={i}
                sections={data.sections}
                picked={picked.includes(i.id)}
                busy={busy}
                onPick={(on) =>
                  setPicked((p) =>
                    on ? [...p, i.id] : p.filter((id) => id !== i.id)
                  )
                }
                onDecide={(d) => void decide([i], d)}
                onSection={(s) =>
                  void send(() =>
                    examsApi.decidePromotion(run.id, [i.id], i.decision, s)
                  )
                }
              />
            ))}
          </TableBody>
        </Table>
      </div>
      <div className='grid gap-2'>
        <h3 className='text-sm font-medium'>{t('exams.promotion.fill')}</h3>
        <ul className='flex flex-wrap gap-2 text-sm'>
          {run.fill.map((f) => {
            const full = f.capacity !== null && f.planned > f.capacity
            return (
              <li
                key={f.section}
                className={
                  full
                    ? 'rounded-md border border-destructive px-2 py-1 text-destructive'
                    : 'rounded-md border px-2 py-1'
                }
              >
                {f.label}: {f.planned}
                {f.capacity !== null && ` / ${f.capacity}`}
              </li>
            )
          })}
        </ul>
        {over.length > 0 && (
          <p className='text-sm text-destructive'>
            {t('exams.promotion.tooFull')}
          </p>
        )}
      </div>
      <div className='flex flex-wrap gap-2'>
        <Button
          onClick={() => setConfirm('apply')}
          disabled={busy || over.length > 0}
        >
          {t('exams.promotion.save')}
        </Button>
        <Button
          variant='outline'
          onClick={() => setConfirm('drop')}
          disabled={busy}
        >
          {t('exams.promotion.again')}
        </Button>
      </div>
      <ConfirmDialog
        open={confirm === 'apply'}
        onOpenChange={(o) => !o && setConfirm(null)}
        title={t('exams.promotion.save')}
        desc={t('exams.promotion.saveHelp', {
          to: run.to?.name ?? '',
          ...Object.fromEntries(totals),
        })}
        confirmText={t('exams.promotion.save')}
        isLoading={busy}
        handleConfirm={() => void apply()}
      />
      <ConfirmDialog
        open={confirm === 'drop'}
        onOpenChange={(o) => !o && setConfirm(null)}
        title={t('exams.promotion.again')}
        desc={t('exams.promotion.againHelp')}
        confirmText={t('exams.promotion.again')}
        destructive
        isLoading={busy}
        handleConfirm={() => void drop()}
      />
    </div>
  )
}

function ItemRow({
  item,
  sections,
  picked,
  busy,
  onPick,
  onDecide,
  onSection,
}: {
  item: PromotionItem
  sections: Promotion['sections']
  picked: boolean
  busy: boolean
  onPick: (on: boolean) => void
  onDecide: (d: PromotionDecision) => void
  onSection: (s: string) => void
}) {
  const { t } = useTranslation()
  const placed = item.decision === 'promote' || item.decision === 'repeat'
  const changed = item.decision !== item.suggestion

  return (
    <TableRow>
      <TableCell>
        <Checkbox
          aria-label={item.student.name}
          checked={picked}
          onCheckedChange={(c) => onPick(c === true)}
        />
      </TableCell>
      <TableCell>
        <div className='font-medium'>{item.student.name}</div>
        <div className='text-xs text-muted-foreground'>
          {item.student.student_no}
        </div>
      </TableCell>
      <TableCell className='text-end tabular-nums'>
        {item.average === null ? '—' : item.average.toFixed(2)}
      </TableCell>
      <TableCell className='text-end tabular-nums'>{item.failed}</TableCell>
      <TableCell>
        <div>{t(`exams.promotion.decision.${item.suggestion}`)}</div>
        {item.reason && (
          <div className='text-xs text-muted-foreground'>{item.reason}</div>
        )}
      </TableCell>
      <TableCell>
        <Select
          value={item.decision}
          disabled={busy}
          onValueChange={(v) => onDecide(v as PromotionDecision)}
        >
          <SelectTrigger
            className='w-32'
            aria-label={t('exams.promotion.decisionFor', {
              name: item.student.name,
            })}
          >
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {DECISIONS.map((d) => (
              <SelectItem key={d} value={d}>
                {t(`exams.promotion.decision.${d}`)}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {changed && (
          <span className='ms-2 text-xs text-muted-foreground'>
            {t('exams.promotion.changed')}
          </span>
        )}
      </TableCell>
      <TableCell>
        {placed ? (
          <Select
            value={item.to_section?.id ?? ''}
            disabled={busy}
            onValueChange={onSection}
          >
            <SelectTrigger
              className='w-40'
              aria-label={t('exams.promotion.sectionFor', {
                name: item.student.name,
              })}
            >
              <SelectValue placeholder={t('exams.promotion.chooseSection')} />
            </SelectTrigger>
            <SelectContent>
              {sections.map((s) => (
                <SelectItem key={s.id} value={s.id}>
                  {s.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        ) : (
          '—'
        )}
      </TableCell>
    </TableRow>
  )
}

function Finished({ data }: { data: Promotion }) {
  const { t } = useTranslation()
  const can = useCan()
  const client = useQueryClient()
  const run = data.run!
  const [busy, setBusy] = useState(false)
  const totals = DECISIONS.map(
    (d) => [d, run.items.filter((i) => i.decision === d).length] as const
  )

  async function step(call: () => Promise<unknown>, done: string) {
    setBusy(true)
    try {
      await call()
      toast.success(done)
      await client.invalidateQueries({ queryKey: ['exams'] })
      await client.invalidateQueries({ queryKey: ['academic'] })
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  const to = run.to

  return (
    <div className='grid max-w-2xl gap-4 rounded-lg border p-4'>
      <p className='font-medium'>
        {t('exams.promotion.done', { from: data.from.name, to: to?.name })}
      </p>
      <ul className='flex flex-wrap gap-2'>
        {totals.map(([d, n]) => (
          <li key={d}>
            <Badge variant='outline'>
              {t(`exams.promotion.decision.${d}`)}: {n}
            </Badge>
          </li>
        ))}
      </ul>
      {can('academic.manage') && to && (
        <div className='grid gap-2'>
          <p className='text-sm text-muted-foreground'>
            {t('exams.promotion.next')}
          </p>
          <div className='flex flex-wrap gap-2'>
            {!to.current && (
              <Button
                disabled={busy}
                onClick={() =>
                  void step(
                    () => examsApi.makeCurrent(to.id),
                    t('exams.promotion.madeCurrent', { year: to.name })
                  )
                }
              >
                {t('exams.promotion.makeCurrent', { year: to.name })}
              </Button>
            )}
            {to.current && !data.from.current && !data.from.archived && (
              <Button
                variant='outline'
                disabled={busy}
                onClick={() =>
                  void step(
                    () => examsApi.archiveYear(data.from.id),
                    t('exams.promotion.archived', { year: data.from.name })
                  )
                }
              >
                {t('exams.promotion.archive', { year: data.from.name })}
              </Button>
            )}
          </div>
        </div>
      )}
    </div>
  )
}
