import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus, Sparkles, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, post, put } from '@/lib/api'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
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
import { Switch } from '@/components/ui/switch'
import { type Person, type Schedule, dayName } from './api'

interface Rules {
  teacher_max_per_day: number
  teacher_max_per_week: number
  unavailable: {
    teacher: { id: string; name: string | null }
    times: { weekday: number; period: string | null }[]
  }[]
  doubles: { class: string; subject: string; doubles: number }[]
}

interface ClassRow {
  id: string
  name: string
  sections: { id: string; name: string }[]
  subjects: {
    subject: string
    name: string
    is_elective: boolean
    periods_per_week: number | null
  }[]
}

interface Result {
  seed: number
  applied: boolean
  sections: number
  placed: number
  wanted: number
  replaced: number
  missing: { section: string; subject: string; count: number; reason: string }[]
  no_teacher: number
}

const WHOLE_DAY = '__day__'

/** Rules for the automatic timetable, and the generator (Pro). */
export function Generator() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const rules = useQuery({
    queryKey: ['timetable', 'rules'],
    queryFn: () => get<Rules>('/timetable/rules'),
  })
  const classes = useQuery({
    queryKey: ['academic', 'classes'],
    queryFn: () => get<{ data: ClassRow[] }>('/academic/classes'),
  })
  const failed = (e: unknown) =>
    toast.error(
      e instanceof ApiError
        ? (Object.values(e.errors)[0]?.[0] ?? e.message)
        : t('app.error')
    )
  const saved = async (fresh: Rules) => {
    client.setQueryData(['timetable', 'rules'], fresh)
    toast.success(t('timetable.gen.saved'))
  }

  if (!rules.data || !classes.data)
    return <p className='text-muted-foreground'>{t('app.loading')}</p>

  return (
    <div className='grid gap-4 lg:grid-cols-2'>
      <Generate classes={classes.data.data} />
      <Limits
        rules={rules.data}
        onSave={(v) =>
          put<Rules>('/timetable/rules/settings', v).then(saved).catch(failed)
        }
      />
      <Unavailable rules={rules.data} onSaved={saved} onFailed={failed} />
      <Doubles
        rules={rules.data}
        classes={classes.data.data}
        onSaved={saved}
        onFailed={failed}
      />
    </div>
  )
}

function Generate({ classes }: { classes: ClassRow[] }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const sections = classes.flatMap((c) =>
    c.sections.map((s) => ({ id: s.id, name: `${c.name} ${s.name}` }))
  )
  const [chosen, setChosen] = useState<string[]>(sections.map((s) => s.id))
  const [keep, setKeep] = useState(true)
  const [preview, setPreview] = useState<Result | null>(null)
  const [busy, setBusy] = useState(false)

  async function run(apply: boolean) {
    setBusy(true)
    try {
      const result = await post<Result>('/timetable/generate', {
        sections: chosen,
        keep_existing: keep,
        apply,
        // Apply exactly what the preview showed.
        seed: apply && preview ? preview.seed : undefined,
      })
      if (apply) {
        setPreview(null)
        toast.success(t('timetable.gen.applied', { count: result.placed }))
        await client.invalidateQueries({ queryKey: ['timetable'] })
      } else {
        setPreview(result)
      }
    } catch (e) {
      toast.error(
        e instanceof ApiError
          ? (Object.values(e.errors)[0]?.[0] ?? e.message)
          : t('app.error')
      )
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card className='lg:col-span-2'>
      <CardHeader>
        <CardTitle className='flex items-center gap-2'>
          <Sparkles className='size-5' /> {t('timetable.gen.title')}
        </CardTitle>
      </CardHeader>
      <CardContent className='grid gap-4'>
        <p className='text-sm text-muted-foreground'>
          {t('timetable.gen.help')}
        </p>
        <fieldset className='grid gap-2'>
          <legend className='mb-1 text-sm font-medium'>
            {t('timetable.gen.sections')}
          </legend>
          <div className='flex flex-wrap gap-x-4 gap-y-2'>
            {sections.map((s) => (
              <label key={s.id} className='flex items-center gap-2 text-sm'>
                <Checkbox
                  checked={chosen.includes(s.id)}
                  onCheckedChange={(v) => {
                    setPreview(null)
                    setChosen((c) =>
                      v === true ? [...c, s.id] : c.filter((x) => x !== s.id)
                    )
                  }}
                />
                {s.name}
              </label>
            ))}
          </div>
        </fieldset>
        <label className='flex w-fit items-center gap-2 text-sm'>
          <Switch
            checked={keep}
            onCheckedChange={(v) => {
              setPreview(null)
              setKeep(v)
            }}
          />
          {t('timetable.gen.keep')}
        </label>
        <div className='flex flex-wrap gap-2'>
          <Button
            variant='outline'
            disabled={busy || chosen.length === 0}
            onClick={() => void run(false)}
          >
            {t('timetable.gen.preview')}
          </Button>
          <Button disabled={busy || !preview} onClick={() => void run(true)}>
            {t('timetable.gen.apply')}
          </Button>
        </div>
        {preview && (
          <Alert
            variant={preview.missing.length > 0 ? 'destructive' : 'default'}
          >
            <AlertTitle>
              {t('timetable.gen.result', {
                placed: preview.placed,
                wanted: preview.wanted,
              })}
            </AlertTitle>
            <AlertDescription>
              <ul className='mt-1 list-disc space-y-0.5 ps-5'>
                {!keep && preview.replaced > 0 && (
                  <li>
                    {t('timetable.gen.replaces', { count: preview.replaced })}
                  </li>
                )}
                {preview.no_teacher > 0 && (
                  <li>
                    {t('timetable.gen.noTeacher', {
                      count: preview.no_teacher,
                    })}
                  </li>
                )}
                {preview.missing.map((m) => (
                  <li key={`${m.section}-${m.subject}`}>
                    {t('timetable.gen.missing', {
                      count: m.count,
                      subject: m.subject,
                      section: m.section,
                    })}{' '}
                    {m.reason}
                  </li>
                ))}
              </ul>
            </AlertDescription>
          </Alert>
        )}
      </CardContent>
    </Card>
  )
}

function Limits({
  rules,
  onSave,
}: {
  rules: Rules
  onSave: (v: {
    teacher_max_per_day: number
    teacher_max_per_week: number
  }) => void
}) {
  const { t } = useTranslation()
  const [day, setDay] = useState(String(rules.teacher_max_per_day))
  const [week, setWeek] = useState(String(rules.teacher_max_per_week))

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('timetable.gen.limits')}</CardTitle>
      </CardHeader>
      <CardContent className='grid gap-3'>
        <div className='grid grid-cols-2 gap-3'>
          <div className='grid gap-1'>
            <Label htmlFor='max-day'>{t('timetable.gen.maxDay')}</Label>
            <Input
              id='max-day'
              inputMode='numeric'
              value={day}
              onChange={(e) => setDay(e.target.value.replace(/\D/g, ''))}
            />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='max-week'>{t('timetable.gen.maxWeek')}</Label>
            <Input
              id='max-week'
              inputMode='numeric'
              value={week}
              onChange={(e) => setWeek(e.target.value.replace(/\D/g, ''))}
            />
          </div>
        </div>
        <Button
          variant='outline'
          className='justify-self-start'
          onClick={() =>
            onSave({
              teacher_max_per_day: Number(day),
              teacher_max_per_week: Number(week),
            })
          }
        >
          {t('app.save')}
        </Button>
      </CardContent>
    </Card>
  )
}

function Unavailable({
  rules,
  onSaved,
  onFailed,
}: {
  rules: Rules
  onSaved: (r: Rules) => Promise<void>
  onFailed: (e: unknown) => void
}) {
  const { t, i18n } = useTranslation()
  const people = useQuery({
    queryKey: ['timetable', 'teachers'],
    queryFn: () => get<{ data: Person[] }>('/timetable/teachers'),
  })
  const bells = useQuery({
    queryKey: ['timetable', 'bells'],
    queryFn: () => get<{ data: Schedule[] }>('/timetable/bells'),
  })
  const [teacher, setTeacher] = useState('')
  const current =
    rules.unavailable.find((u) => u.teacher.id === teacher)?.times ?? []
  const [rows, setRows] = useState<
    { weekday: number; period: string | null }[] | null
  >(null)
  const list = rows ?? current
  const days = (bells.data?.data ?? []).flatMap((s) =>
    s.weekdays.map((d) => ({
      weekday: d,
      periods: s.periods.filter((p) => !p.is_break),
    }))
  )
  const [weekday, setWeekday] = useState('')
  const [period, setPeriod] = useState(WHOLE_DAY)

  const save = (next: { weekday: number; period: string | null }[]) =>
    put<Rules>(`/timetable/rules/teachers/${teacher}`, { unavailable: next })
      .then((r) => {
        setRows(null)
        return onSaved(r)
      })
      .catch(onFailed)

  const periodName = (id: string | null) =>
    id === null
      ? t('timetable.gen.wholeDay')
      : (days.flatMap((d) => d.periods).find((p) => p.id === id)?.name ?? '')

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('timetable.gen.unavailable')}</CardTitle>
      </CardHeader>
      <CardContent className='grid gap-3'>
        <Select
          value={teacher}
          onValueChange={(v) => {
            setTeacher(v)
            setRows(null)
          }}
        >
          <SelectTrigger className='w-full' aria-label={t('timetable.teacher')}>
            <SelectValue placeholder={t('timetable.gen.chooseTeacher')} />
          </SelectTrigger>
          <SelectContent>
            {people.data?.data.map((p) => (
              <SelectItem key={p.id} value={p.id}>
                {p.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {teacher && (
          <>
            {list.length === 0 ? (
              <p className='text-sm text-muted-foreground'>
                {t('timetable.gen.alwaysFree')}
              </p>
            ) : (
              <ul className='divide-y rounded-md border text-sm'>
                {list.map((r, i) => (
                  <li
                    key={`${r.weekday}-${r.period ?? 'day'}`}
                    className='flex items-center justify-between px-3 py-1.5'
                  >
                    {dayName(r.weekday, i18n.language)} · {periodName(r.period)}
                    <Button
                      variant='ghost'
                      size='icon'
                      aria-label={t('timetable.gen.removeTime')}
                      onClick={() => void save(list.filter((_, j) => j !== i))}
                    >
                      <Trash2 />
                    </Button>
                  </li>
                ))}
              </ul>
            )}
            <div className='grid gap-2 sm:grid-cols-[1fr_1fr_auto]'>
              <Select value={weekday} onValueChange={(v) => setWeekday(v)}>
                <SelectTrigger aria-label={t('timetable.day')}>
                  <SelectValue placeholder={t('timetable.day')} />
                </SelectTrigger>
                <SelectContent>
                  {days.map((d) => (
                    <SelectItem key={d.weekday} value={String(d.weekday)}>
                      {dayName(d.weekday, i18n.language)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <Select value={period} onValueChange={setPeriod}>
                <SelectTrigger aria-label={t('timetable.gen.period')}>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={WHOLE_DAY}>
                    {t('timetable.gen.wholeDay')}
                  </SelectItem>
                  {days
                    .find((d) => String(d.weekday) === weekday)
                    ?.periods.map((p) => (
                      <SelectItem key={p.id} value={p.id}>
                        {p.name} ({p.starts_at})
                      </SelectItem>
                    ))}
                </SelectContent>
              </Select>
              <Button
                variant='outline'
                disabled={weekday === ''}
                onClick={() =>
                  void save([
                    ...list,
                    {
                      weekday: Number(weekday),
                      period: period === WHOLE_DAY ? null : period,
                    },
                  ])
                }
              >
                <Plus /> {t('timetable.add')}
              </Button>
            </div>
          </>
        )}
      </CardContent>
    </Card>
  )
}

function Doubles({
  rules,
  classes,
  onSaved,
  onFailed,
}: {
  rules: Rules
  classes: ClassRow[]
  onSaved: (r: Rules) => Promise<void>
  onFailed: (e: unknown) => void
}) {
  const { t } = useTranslation()
  const [classId, setClassId] = useState(classes[0]?.id ?? '')
  const chosen = classes.find((c) => c.id === classId)
  const subjects = (chosen?.subjects ?? []).filter(
    (s) => !s.is_elective && (s.periods_per_week ?? 0) >= 2
  )
  const [values, setValues] = useState<Record<string, string>>({})
  const valueOf = (subject: string) =>
    values[`${classId}:${subject}`] ??
    String(
      rules.doubles.find((d) => d.class === classId && d.subject === subject)
        ?.doubles ?? 0
    )

  return (
    <Card className='lg:col-span-2'>
      <CardHeader>
        <CardTitle>{t('timetable.gen.doubles')}</CardTitle>
      </CardHeader>
      <CardContent className='grid gap-3'>
        <Select value={classId} onValueChange={setClassId}>
          <SelectTrigger
            className='w-full sm:w-64'
            aria-label={t('timetable.gen.class')}
          >
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {classes.map((c) => (
              <SelectItem key={c.id} value={c.id}>
                {c.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {subjects.length === 0 ? (
          <p className='text-sm text-muted-foreground'>
            {t('timetable.gen.noDoubleSubjects')}
          </p>
        ) : (
          <div className='grid gap-2 sm:grid-cols-2 lg:grid-cols-3'>
            {subjects.map((s) => (
              <div
                key={s.subject}
                className='flex items-center justify-between gap-2 rounded-md border px-3 py-2'
              >
                <Label htmlFor={`dbl-${s.subject}`} className='font-normal'>
                  {s.name}
                  <span className='text-muted-foreground'>
                    {' '}
                    (
                    {t('timetable.gen.perWeek', {
                      count: s.periods_per_week ?? 0,
                    })}
                    )
                  </span>
                </Label>
                <Input
                  id={`dbl-${s.subject}`}
                  className='w-16'
                  inputMode='numeric'
                  value={valueOf(s.subject)}
                  onChange={(e) =>
                    setValues((v) => ({
                      ...v,
                      [`${classId}:${s.subject}`]: e.target.value.replace(
                        /\D/g,
                        ''
                      ),
                    }))
                  }
                />
              </div>
            ))}
          </div>
        )}
        <p className='text-xs text-muted-foreground'>
          {t('timetable.gen.doublesHelp')}
        </p>
        {subjects.length > 0 && (
          <Button
            variant='outline'
            className='justify-self-start'
            onClick={() =>
              void put<Rules>(`/timetable/rules/classes/${classId}`, {
                doubles: subjects.map((s) => ({
                  subject: s.subject,
                  doubles: Number(valueOf(s.subject) || 0),
                })),
              })
                .then(onSaved)
                .catch(onFailed)
            }
          >
            {t('app.save')}
          </Button>
        )}
      </CardContent>
    </Card>
  )
}
