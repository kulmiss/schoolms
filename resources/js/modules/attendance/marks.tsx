import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { moduleOn, useMe } from '@/lib/session'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { attendanceApi, type Kind, STATUS_COLORS } from './api'

const KINDS: Kind[] = ['present', 'absent', 'late', 'excused']
const COLORS = ['green', 'red', 'amber', 'blue', 'gray', 'purple']

/** The office's settings: daily or per lesson, and the school's marks. */
export function AttendanceMarks() {
  const { t } = useTranslation()
  const me = useMe()
  const client = useQueryClient()
  const statuses = useQuery({
    queryKey: ['attendance', 'statuses'],
    queryFn: attendanceApi.statuses,
  })
  const [name, setName] = useState('')
  const [code, setCode] = useState('')
  const [color, setColor] = useState('purple')
  const [countsAs, setCountsAs] = useState<Kind>('excused')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const timetable = moduleOn(me, 'timetable')

  const refresh = () => client.invalidateQueries({ queryKey: ['attendance'] })
  const failed = (e: unknown) =>
    toast.error(e instanceof ApiError ? e.message : t('app.error'))

  async function add(e: React.FormEvent) {
    e.preventDefault()
    setErrors({})
    try {
      await attendanceApi.addStatus({ name, code, color, counts_as: countsAs })
      setName('')
      setCode('')
      await refresh()
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0) {
        setErrors(
          Object.fromEntries(
            Object.entries(err.errors).map(([k, m]) => [k, m[0] ?? ''])
          )
        )
      } else {
        failed(err)
      }
    }
  }

  if (!statuses.data) return null

  return (
    <div className='grid gap-4'>
      <Card>
        <CardHeader>
          <CardTitle>
            <h2>{t('attendance.mode.title')}</h2>
          </CardTitle>
        </CardHeader>
        <CardContent className='grid gap-2'>
          <RadioGroup
            value={statuses.data.mode}
            onValueChange={(v) =>
              void attendanceApi
                .updateSettings({ mode: v as 'daily' | 'period' })
                .then(refresh)
                .then(() => toast.success(t('attendance.mode.saved')))
                .catch(failed)
            }
          >
            {(['daily', 'period'] as const).map((m) => (
              <div key={m} className='flex items-center gap-2'>
                <RadioGroupItem
                  id={`attendance-mode-${m}`}
                  value={m}
                  disabled={m === 'period' && !timetable}
                />
                <Label htmlFor={`attendance-mode-${m}`}>
                  {t(`attendance.mode.${m}`)}
                </Label>
              </div>
            ))}
          </RadioGroup>
          {!timetable && (
            <p className='text-xs text-muted-foreground'>
              {t('attendance.mode.needsTimetable')}
            </p>
          )}
        </CardContent>
      </Card>

      {(moduleOn(me, 'attendance.qr') || moduleOn(me, 'attendance.staff')) && (
        <GateSettings
          key={`${statuses.data.settings.late_after}|${statuses.data.settings.staff_self}`}
          lateAfter={statuses.data.settings.late_after}
          staffSelf={statuses.data.settings.staff_self}
          showLate={moduleOn(me, 'attendance.qr')}
          showStaff={moduleOn(me, 'attendance.staff')}
          onSaved={refresh}
        />
      )}

      <Card>
        <CardHeader>
          <CardTitle>
            <h2>{t('attendance.marks.title')}</h2>
          </CardTitle>
          <p className='text-sm text-muted-foreground'>
            {t('attendance.marks.help')}
          </p>
        </CardHeader>
        <CardContent className='grid gap-4'>
          <ul className='divide-y rounded-md border'>
            {statuses.data.data.map((s) => (
              <li key={s.id} className='flex flex-wrap items-center gap-3 p-3'>
                <span
                  className={cn(
                    'inline-flex size-9 items-center justify-center rounded-md font-semibold',
                    STATUS_COLORS[s.color]
                  )}
                  aria-hidden
                >
                  {s.code}
                </span>
                <div className='min-w-0 flex-1'>
                  <p className='font-medium'>{s.name}</p>
                  <p className='text-xs text-muted-foreground'>
                    {t(`attendance.kinds.${s.counts_as}`)}
                    {s.key && ` · ${t('attendance.marks.builtIn')}`}
                  </p>
                </div>
                <div className='flex items-center gap-2'>
                  <Switch
                    id={`attendance-active-${s.id}`}
                    checked={s.is_active}
                    disabled={s.key === 'present'}
                    onCheckedChange={(on) =>
                      void attendanceApi
                        .updateStatus(s.id, { is_active: on })
                        .then(refresh)
                        .catch(failed)
                    }
                  />
                  <Label
                    htmlFor={`attendance-active-${s.id}`}
                    className='text-sm'
                  >
                    {t('attendance.marks.active')}
                  </Label>
                </div>
                {!s.key && (
                  <Button
                    variant='ghost'
                    size='icon'
                    aria-label={t('attendance.marks.delete', { name: s.name })}
                    onClick={() =>
                      void attendanceApi
                        .deleteStatus(s.id)
                        .then(refresh)
                        .then(() =>
                          toast.success(t('attendance.marks.deleted'))
                        )
                        .catch(failed)
                    }
                  >
                    <Trash2 />
                  </Button>
                )}
              </li>
            ))}
          </ul>

          <form
            onSubmit={(e) => void add(e)}
            noValidate
            className='grid gap-3 sm:grid-cols-5 sm:items-end'
          >
            <div className='grid gap-1 sm:col-span-2'>
              <Label htmlFor='mark-name'>{t('attendance.marks.name')}</Label>
              <Input
                id='mark-name'
                value={name}
                maxLength={40}
                onChange={(e) => setName(e.target.value)}
              />
              {errors.name && (
                <p className='text-sm text-destructive'>{errors.name}</p>
              )}
            </div>
            <div className='grid gap-1'>
              <Label htmlFor='mark-code'>{t('attendance.marks.code')}</Label>
              <Input
                id='mark-code'
                value={code}
                maxLength={3}
                onChange={(e) => setCode(e.target.value)}
              />
              {errors.code && (
                <p className='text-sm text-destructive'>{errors.code}</p>
              )}
            </div>
            <div className='grid gap-1'>
              <Label htmlFor='mark-color'>{t('attendance.marks.color')}</Label>
              <Select value={color} onValueChange={setColor}>
                <SelectTrigger id='mark-color' className='w-full'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {COLORS.map((c) => (
                    <SelectItem key={c} value={c}>
                      {t(`attendance.marks.colors.${c}`)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className='grid gap-1'>
              <Label htmlFor='mark-kind'>
                {t('attendance.marks.countsAs')}
              </Label>
              <Select
                value={countsAs}
                onValueChange={(v) => setCountsAs(v as Kind)}
              >
                <SelectTrigger id='mark-kind' className='w-full'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {KINDS.map((k) => (
                    <SelectItem key={k} value={k}>
                      {t(`attendance.status.${k}`)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <Button
              type='submit'
              className='sm:col-span-5 sm:justify-self-start'
              disabled={name.trim() === '' || code.trim() === ''}
            >
              {t('attendance.marks.add')}
            </Button>
          </form>
        </CardContent>
      </Card>
    </div>
  )
}

function GateSettings({
  lateAfter,
  staffSelf,
  showLate,
  showStaff,
  onSaved,
}: {
  lateAfter: string | null
  staffSelf: boolean
  showLate: boolean
  showStaff: boolean
  onSaved: () => Promise<unknown>
}) {
  const { t } = useTranslation()
  const [late, setLate] = useState(lateAfter ?? '')
  const [self, setSelf] = useState(staffSelf)
  const [error, setError] = useState<string | null>(null)

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setError(null)
    try {
      await attendanceApi.updateSettings({
        ...(showLate ? { late_after: late === '' ? null : late } : {}),
        ...(showStaff ? { staff_self: self } : {}),
      })
      await onSaved()
      toast.success(t('attendance.settingsCard.saved'))
    } catch (err) {
      setError(
        err instanceof ApiError
          ? (err.firstError('late_after') ?? err.message)
          : t('app.error')
      )
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <h2>{t('attendance.settingsCard.title')}</h2>
        </CardTitle>
      </CardHeader>
      <CardContent>
        <form
          onSubmit={(e) => void save(e)}
          noValidate
          className='grid max-w-md gap-4'
        >
          {showLate && (
            <div className='grid gap-1'>
              <Label htmlFor='late-after'>
                {t('attendance.settingsCard.lateAfter')}
              </Label>
              <Input
                id='late-after'
                type='time'
                value={late}
                onChange={(e) => setLate(e.target.value)}
                className='w-40'
              />
              <p className='text-xs text-muted-foreground'>
                {t('attendance.settingsCard.lateHelp')}
              </p>
            </div>
          )}
          {showStaff && (
            <div className='flex items-start gap-3'>
              <Switch
                id='staff-self'
                checked={self}
                onCheckedChange={setSelf}
              />
              <div className='grid gap-1'>
                <Label htmlFor='staff-self'>
                  {t('attendance.settingsCard.staffSelf')}
                </Label>
                <p className='text-xs text-muted-foreground'>
                  {t('attendance.settingsCard.staffSelfHelp')}
                </p>
              </div>
            </div>
          )}
          {error && <p className='text-sm text-destructive'>{error}</p>}
          <Button type='submit' className='w-fit'>
            {t('attendance.settingsCard.save')}
          </Button>
        </form>
      </CardContent>
    </Card>
  )
}
