import { useState } from 'react'
import {
  keepPreviousData,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'
import { Download } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { formatMoney, parseMoney } from '@/lib/money'
import { useCan } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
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
import { SchoolDateField } from '@/components/school-date-field'
import { type DebtorFilters, feesApi } from './api'

const ALL = 'all'

/** Collected vs owed for a school year, per class. */
function CollectionSection({ currency }: { currency: string }) {
  const { t, i18n } = useTranslation()
  const [year, setYear] = useState<string | undefined>(undefined)
  const report = useQuery({
    queryKey: ['fees', 'collection', year ?? 'current'],
    queryFn: () => feesApi.collection(year),
    placeholderData: keepPreviousData,
  })
  const data = report.data
  if (!data) return null
  const money = (a: string) => formatMoney(a, currency, i18n.language)
  const rate = (r: string | null) => (r === null ? '—' : `${r}%`)
  const lines = [
    ...data.classes.map((c, i) => ({
      key: `c${i}`,
      name: c.name ?? t('fees.collection.noClass'),
      line: c,
    })),
    { key: 'total', name: t('fees.debtors.total'), line: data.totals },
  ]

  return (
    <section className='grid gap-3'>
      <div className='flex flex-wrap items-end gap-3'>
        <h3 className='me-auto font-medium'>{t('fees.collection.title')}</h3>
        <div className='grid gap-1'>
          <Label htmlFor='collection-year'>{t('fees.collection.year')}</Label>
          <Select value={data.year.id} onValueChange={setYear}>
            <SelectTrigger id='collection-year' className='w-40'>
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
      </div>
      {data.classes.length === 0 ? (
        <p className='text-muted-foreground'>{t('fees.collection.none')}</p>
      ) : (
        <div className='overflow-x-auto rounded-md border'>
          <table className='w-full border-collapse text-sm'>
            <caption className='sr-only'>{t('fees.collection.title')}</caption>
            <thead>
              <tr className='border-b text-left'>
                <th scope='col' className='p-2'>
                  {t('fees.debtors.class')}
                </th>
                <th scope='col' className='hidden p-2 text-right sm:table-cell'>
                  {t('fees.collection.students')}
                </th>
                <th scope='col' className='p-2 text-right'>
                  {t('fees.collection.charged')}
                </th>
                <th scope='col' className='p-2 text-right'>
                  {t('fees.collection.collected')}
                </th>
                <th scope='col' className='p-2 text-right'>
                  {t('fees.debtors.owed')}
                </th>
                <th scope='col' className='hidden p-2 text-right md:table-cell'>
                  {t('fees.debtors.overdue')}
                </th>
                <th scope='col' className='p-2 text-right'>
                  {t('fees.collection.rate')}
                </th>
              </tr>
            </thead>
            <tbody>
              {lines.map(({ key, name, line }) => (
                <tr
                  key={key}
                  className={`border-b last:border-0 ${key === 'total' ? 'font-medium' : ''}`}
                >
                  <th scope='row' className='p-2 text-left font-normal'>
                    {name}
                  </th>
                  <td className='hidden p-2 text-right sm:table-cell'>
                    {line.students}
                  </td>
                  <td className='p-2 text-right tabular-nums'>
                    {money(line.charged)}
                  </td>
                  <td className='p-2 text-right tabular-nums'>
                    {money(line.collected)}
                  </td>
                  <td className='p-2 text-right tabular-nums'>
                    {money(line.owed)}
                  </td>
                  <td className='hidden p-2 text-right tabular-nums md:table-cell'>
                    {money(line.overdue)}
                  </td>
                  <td className='p-2 text-right tabular-nums'>
                    {rate(line.rate)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  )
}

/** Fee reports: collected vs owed per class, then the debtors list. */
export function DebtorsTab({ currency }: { currency: string }) {
  return (
    <div className='grid gap-8'>
      <CollectionSection currency={currency} />
      <DebtorsSection currency={currency} />
    </div>
  )
}

/** Who owes, most overdue first, with how late the overdue part is. */
function DebtorsSection({ currency }: { currency: string }) {
  const { t, i18n } = useTranslation()
  const dates = useDates()
  const [classId, setClassId] = useState(ALL)
  const [overdue, setOverdue] = useState(false)
  const [minimumText, setMinimumText] = useState('')
  const [minimum, setMinimum] = useState('')
  const [minimumError, setMinimumError] = useState<string | undefined>()
  const [page, setPage] = useState(1)
  const classes = useQuery({
    queryKey: ['fees', 'setup', 'current'],
    queryFn: () => feesApi.setup(),
  }).data?.classes
  const filters: DebtorFilters = {
    class: classId === ALL ? undefined : classId,
    overdue,
    minimum: minimum === '' ? undefined : minimum,
  }
  const list = useQuery({
    queryKey: ['fees', 'debtors', filters, page],
    queryFn: () => feesApi.debtors({ ...filters, page }),
    placeholderData: keepPreviousData,
  })
  const money = (a: string) => formatMoney(a, currency, i18n.language)
  const data = list.data
  const pages = data ? Math.max(1, Math.ceil(data.count / data.per_page)) : 1
  const ageLabels = [
    t('fees.debtors.age1'),
    t('fees.debtors.age2'),
    t('fees.debtors.age3'),
    t('fees.debtors.age4'),
  ]

  function applyMinimum() {
    if (minimumText.trim() === '') {
      setMinimumError(undefined)
      setMinimum('')
      setPage(1)
      return
    }
    const value = parseMoney(minimumText, currency)
    if (value === null) {
      setMinimumError(t('fees.lock.needMinimum'))
      return
    }
    setMinimumError(undefined)
    setMinimum(value)
    setPage(1)
  }

  return (
    <section className='grid gap-4'>
      <h3 className='font-medium'>{t('fees.tabs.debtors')}</h3>
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='debtors-class'>{t('fees.debtors.class')}</Label>
          <Select
            value={classId}
            onValueChange={(v) => {
              setClassId(v)
              setPage(1)
            }}
          >
            <SelectTrigger id='debtors-class' className='w-44'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>
                {t('fees.debtors.allClasses')}
              </SelectItem>
              {(classes ?? []).map((c) => (
                <SelectItem key={c.id} value={c.id}>
                  {c.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <form
          className='grid gap-1'
          onSubmit={(e) => {
            e.preventDefault()
            applyMinimum()
          }}
        >
          <Label htmlFor='debtors-minimum'>{t('fees.debtors.minimum')}</Label>
          <Input
            id='debtors-minimum'
            className='w-36'
            inputMode='decimal'
            maxLength={20}
            value={minimumText}
            onChange={(e) => setMinimumText(e.target.value)}
            onBlur={applyMinimum}
          />
        </form>
        <label className='flex h-9 items-center gap-2 text-sm'>
          <Checkbox
            checked={overdue}
            onCheckedChange={(c) => {
              setOverdue(c === true)
              setPage(1)
            }}
          />
          {t('fees.debtors.overdueOnly')}
        </label>
        <Button
          variant='outline'
          className='ms-auto'
          disabled={!data || data.count === 0}
          onClick={() =>
            void feesApi
              .debtorsCsv(filters, `debtors-${data?.today ?? ''}.csv`)
              .catch((e: unknown) =>
                toast.error(e instanceof ApiError ? e.message : t('app.error'))
              )
          }
        >
          <Download />
          {t('fees.debtors.csv')}
        </Button>
      </div>
      {minimumError && (
        <p className='text-sm text-destructive' role='alert'>
          {minimumError}
        </p>
      )}
      {data && data.count === 0 && (
        <p className='text-muted-foreground'>{t('fees.debtors.none')}</p>
      )}
      {data && data.count > 0 && (
        <>
          <p className='text-sm'>
            {t('fees.debtors.summary', {
              count: data.count,
              owed: money(data.totals.owed),
              overdue: money(data.totals.overdue),
            })}
          </p>
          <div className='overflow-x-auto rounded-md border'>
            <table className='w-full border-collapse text-sm'>
              <caption className='sr-only'>{t('fees.tabs.debtors')}</caption>
              <thead>
                <tr className='border-b text-left'>
                  <th scope='col' className='p-2'>
                    {t('fees.debtors.student')}
                  </th>
                  <th scope='col' className='p-2 text-right'>
                    {t('fees.debtors.owed')}
                  </th>
                  <th scope='col' className='p-2 text-right'>
                    {t('fees.debtors.overdue')}
                  </th>
                  {ageLabels.map((l) => (
                    <th
                      key={l}
                      scope='col'
                      className='hidden p-2 text-right md:table-cell'
                    >
                      {l}
                    </th>
                  ))}
                  <th scope='col' className='p-2'>
                    {t('fees.debtors.oldest')}
                  </th>
                </tr>
              </thead>
              <tbody>
                {data.data.map((r) => (
                  <tr key={r.id} className='border-b last:border-0'>
                    <td className='p-2'>
                      <div className='font-medium'>{r.name}</div>
                      <div className='text-xs text-muted-foreground'>
                        {[r.number, r.place].filter(Boolean).join(' · ')}
                        {r.status !== 'active' && (
                          <Badge variant='outline' className='ms-1'>
                            {t('fees.students.former')}
                          </Badge>
                        )}
                      </div>
                    </td>
                    <td className='p-2 text-right tabular-nums'>
                      {money(r.owed)}
                    </td>
                    <td className='p-2 text-right font-medium tabular-nums'>
                      {money(r.overdue)}
                    </td>
                    {r.ages.map((a, i) => (
                      <td
                        key={ageLabels[i]}
                        className='hidden p-2 text-right tabular-nums md:table-cell'
                      >
                        {money(a)}
                      </td>
                    ))}
                    <td className='p-2'>
                      {r.oldest_due ? dates.day(r.oldest_due) : '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
              <tfoot>
                <tr className='border-t font-medium'>
                  <th scope='row' className='p-2 text-left'>
                    {t('fees.debtors.total')}
                  </th>
                  <td className='p-2 text-right tabular-nums'>
                    {money(data.totals.owed)}
                  </td>
                  <td className='p-2 text-right tabular-nums'>
                    {money(data.totals.overdue)}
                  </td>
                  {data.totals.ages.map((a, i) => (
                    <td
                      key={ageLabels[i]}
                      className='hidden p-2 text-right tabular-nums md:table-cell'
                    >
                      {money(a)}
                    </td>
                  ))}
                  <td />
                </tr>
              </tfoot>
            </table>
          </div>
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
        </>
      )}
    </section>
  )
}

/** Fees due a reminder on a day (sending comes with messages in Phase 6). */
export function RemindersTab({ currency }: { currency: string }) {
  const { t, i18n } = useTranslation()
  const dates = useDates()
  const [day, setDay] = useState<string | null>(null)
  const list = useQuery({
    queryKey: ['fees', 'reminders', day ?? 'today'],
    queryFn: () => feesApi.reminders(day ?? ''),
  })
  const data = list.data
  const money = (a: string) => formatMoney(a, currency, i18n.language)

  return (
    <div className='grid gap-4'>
      <p className='text-sm text-muted-foreground'>
        {t('fees.reminders.help')}
      </p>
      <div className='grid w-fit gap-1'>
        <Label htmlFor='reminders-day'>{t('fees.reminders.day')}</Label>
        <SchoolDateField
          id='reminders-day'
          value={day ?? data?.day ?? ''}
          onChange={setDay}
        />
      </div>
      {data && data.schedule.length === 0 && (
        <p className='text-muted-foreground'>{t('fees.reminders.off')}</p>
      )}
      {data && data.schedule.length > 0 && data.data.length === 0 && (
        <p className='text-muted-foreground'>{t('fees.reminders.none')}</p>
      )}
      {data && data.data.length > 0 && (
        <ul className='grid gap-2'>
          {data.data.map((r) => (
            <li key={r.id} className='grid gap-1 rounded-md border p-3 text-sm'>
              <div className='flex flex-wrap items-baseline gap-x-3'>
                <span className='font-medium'>{r.name}</span>
                <span className='text-muted-foreground'>
                  {[r.number, r.place].filter(Boolean).join(' · ')}
                </span>
                <span className='ms-auto font-medium tabular-nums'>
                  {money(r.total)}
                </span>
              </div>
              <ul className='grid gap-0.5 text-muted-foreground'>
                {r.items.map((i) => (
                  <li key={`${i.description}-${i.due_on}`}>
                    {i.description} · {dates.day(i.due_on)} · {money(i.balance)}{' '}
                    · {offsetText(t, i.offset)}
                  </li>
                ))}
              </ul>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

type T = ReturnType<typeof useTranslation>['t']

function offsetText(t: T, offset: number): string {
  if (offset === 0) return t('fees.reminders.onDay')
  return offset < 0
    ? t('fees.reminders.before', { count: -offset })
    : t('fees.reminders.late', { count: offset })
}

/** The school's reminder days (fees.manage edits; D113). */
export function ReminderScheduleCard() {
  const can = useCan()
  const list = useQuery({
    queryKey: ['fees', 'reminders', 'today'],
    queryFn: () => feesApi.reminders(''),
  })
  if (!list.data) return null
  return (
    <ScheduleForm
      key={list.data.schedule.join(',')}
      schedule={list.data.schedule}
      editable={can('fees.manage')}
    />
  )
}

function ScheduleForm({
  schedule,
  editable,
}: {
  schedule: number[]
  editable: boolean
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [text, setText] = useState(schedule.join(', '))
  const [error, setError] = useState<string | undefined>()
  const [busy, setBusy] = useState(false)
  const [saved, setSaved] = useState(schedule)

  async function save() {
    const parts = text
      .split(',')
      .map((p) => p.trim())
      .filter((p) => p !== '')
    const days = parts.map(Number)
    if (
      parts.some((p) => !/^-?\d+$/.test(p)) ||
      days.some((d) => d < -60 || d > 365) ||
      new Set(days).size !== days.length ||
      days.length > 8
    ) {
      setError(t('fees.reminders.badDays'))
      return
    }
    setError(undefined)
    setBusy(true)
    try {
      const next = (await feesApi.saveReminderDays(days)).schedule
      setSaved(next)
      setText(next.join(', '))
      void client.invalidateQueries({ queryKey: ['fees', 'reminders'] })
      toast.success(t('fees.rules.saved'))
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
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
      <h3 className='font-medium'>{t('fees.reminders.title')}</h3>
      <p className='text-sm text-muted-foreground'>
        {t('fees.reminders.scheduleHelp')}
      </p>
      <p className='text-sm'>
        {saved.length === 0
          ? t('fees.reminders.off')
          : saved.map((d) => offsetText(t, d)).join(' · ')}
      </p>
      <div className='grid gap-1'>
        <Label htmlFor='reminder-days'>{t('fees.reminders.days')}</Label>
        <Input
          id='reminder-days'
          className='w-56'
          value={text}
          maxLength={60}
          disabled={!editable}
          onChange={(e) => setText(e.target.value)}
        />
        {error && (
          <p className='text-sm text-destructive' role='alert'>
            {error}
          </p>
        )}
      </div>
      {editable && (
        <div>
          <Button type='submit' disabled={busy}>
            {t('fees.reminders.save')}
          </Button>
        </div>
      )}
    </form>
  )
}
