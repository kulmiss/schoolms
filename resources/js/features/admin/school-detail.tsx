import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from '@tanstack/react-router'
import { AdminCredits } from '@/modules/notifications/admin-credits'
import { ArrowLeft } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, patch, put } from '@/lib/api'
import { platformCan } from '@/lib/platform'
import { useMe } from '@/lib/session'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { AdminPage } from './admin-page'
import { adminDate } from './format'
import { AdminSchoolBilling } from './school-billing'
import { StatusBadge } from './status-badge'
import { SwitchSelect } from './switch-select'
import { KeepDaysSelect, MaintenanceForm, RetentionCard } from './tools'
import { type MaintenanceState, keepDaysValue } from './tools-data'
import { type AdminSchool, type Overview, type Switch } from './types'
import { ViewAsButton } from './view-as'

interface Detail extends AdminSchool {
  people: number
  branches: number
  timezone: string
  calendar: string
  setup_completed: boolean
  features: {
    key: string
    module: string
    enabled: boolean
    core: boolean
    school_switch: Switch
  }[]
  maintenance: MaintenanceState | null
  delete_data_on: string | null
  data_deleted: boolean
}

const SETTABLE = ['active', 'read_only', 'suspended', 'closed'] as const

export function AdminSchoolDetail() {
  const { t } = useTranslation()
  const { id } = useParams({ from: '/admin/schools/$id' })
  const me = useMe()
  const client = useQueryClient()
  const school = useQuery({
    queryKey: ['platform', 'school', id],
    queryFn: () => get<Detail>(`/platform/schools/${id}`),
  })
  const plans = useQuery({
    queryKey: ['platform', 'overview'],
    queryFn: () => get<Overview>('/platform/overview'),
  })
  const [plan, setPlan] = useState<string | null>(null)
  const [status, setStatus] = useState<string | null>(null)
  const [reason, setReason] = useState('')
  const [keep, setKeep] = useState('90')
  const [confirmCode, setConfirmCode] = useState('')
  const [saving, setSaving] = useState(false)

  const data = school.data
  const canPlan = platformCan(me, 'schools.plan')
  const canStatus = platformCan(me, 'schools.status')
  const canSwitch = platformCan(me, 'features.manage')
  const chosenPlan = plan ?? data?.plan?.key ?? ''
  const chosenStatus = status ?? data?.status ?? 'active'
  const changed =
    (plan !== null && plan !== data?.plan?.key) ||
    (status !== null && status !== data?.status)
  // Closing is final (D170): the school code must be typed to confirm.
  const closing = status === 'closed' && data?.status !== 'closed'
  const closeConfirmed =
    !closing ||
    confirmCode.trim().toLowerCase() === (data?.code ?? '').toLowerCase()

  async function refresh() {
    await client.invalidateQueries({ queryKey: ['platform'] })
  }

  async function save() {
    setSaving(true)
    try {
      await patch(`/platform/schools/${id}`, {
        ...(plan !== null && plan !== data?.plan?.key ? { plan } : {}),
        ...(status !== null && status !== data?.status ? { status } : {}),
        ...(closing ? { keep_days: keepDaysValue(keep) } : {}),
        reason: reason.trim(),
      })
      // Load the saved values first, so the form never shows the old ones.
      await refresh()
      setPlan(null)
      setStatus(null)
      setReason('')
      setConfirmCode('')
      toast.success(t('app.saved'))
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setSaving(false)
    }
  }

  async function setSwitch(key: string, enabled: Switch) {
    try {
      await put(`/platform/schools/${id}/features`, { key, enabled })
      toast.success(t('app.saved'))
      await refresh()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    }
  }

  return (
    <AdminPage
      title={data?.name ?? t('app.loading')}
      description={data ? `${data.code} · ${data.country ?? '—'}` : ''}
      actions={
        <div className='flex flex-wrap gap-2'>
          {data &&
            platformCan(me, 'view_as') &&
            data.status !== 'suspended' &&
            data.status !== 'closed' && <ViewAsButton school={id} />}
          <Button variant='outline' asChild>
            <Link to='/admin/schools'>
              <ArrowLeft /> {t('admin.schools.title')}
            </Link>
          </Button>
        </div>
      }
    >
      {data && (
        <div className='grid gap-4 lg:grid-cols-2'>
          <Card>
            <CardHeader>
              <CardTitle>{t('admin.school.facts')}</CardTitle>
            </CardHeader>
            <CardContent>
              <dl className='grid grid-cols-2 gap-x-4 gap-y-2 text-sm'>
                <dt className='text-muted-foreground'>
                  {t('admin.schools.status')}
                </dt>
                <dd>
                  <StatusBadge status={data.status} />
                </dd>
                <dt className='text-muted-foreground'>
                  {t('admin.schools.plan')}
                </dt>
                <dd>{data.plan?.name ?? '—'}</dd>
                <dt className='text-muted-foreground'>
                  {t('admin.schools.owner')}
                </dt>
                <dd className='break-all'>
                  {data.owner
                    ? `${data.owner.name} (${data.owner.email ?? '—'})`
                    : '—'}
                </dd>
                <dt className='text-muted-foreground'>
                  {t('admin.schools.people')}
                </dt>
                <dd>{data.people}</dd>
                <dt className='text-muted-foreground'>
                  {t('admin.school.branches')}
                </dt>
                <dd>{data.branches}</dd>
                <dt className='text-muted-foreground'>
                  {t('admin.school.setup')}
                </dt>
                <dd>
                  {data.setup_completed ? t('activity.yes') : t('activity.no')}
                </dd>
                <dt className='text-muted-foreground'>
                  {t('admin.school.calendar')}
                </dt>
                <dd>
                  {t(`signup.${data.calendar}`, {
                    defaultValue: data.calendar,
                  })}{' '}
                  · {data.timezone} · {data.currency}
                </dd>
                <dt className='text-muted-foreground'>
                  {t('admin.schools.created')}
                </dt>
                <dd>{adminDate(data.created_at)}</dd>
              </dl>
            </CardContent>
          </Card>

          {(canPlan || canStatus) && data.status !== 'closed' && (
            <Card>
              <CardHeader>
                <CardTitle>{t('admin.school.change')}</CardTitle>
              </CardHeader>
              <CardContent className='space-y-4'>
                {canPlan && (
                  <div className='space-y-2'>
                    <Label htmlFor='plan'>{t('admin.schools.plan')}</Label>
                    <Select value={chosenPlan} onValueChange={setPlan}>
                      <SelectTrigger id='plan' className='w-full'>
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        {plans.data?.by_plan.map((p) => (
                          <SelectItem key={p.key} value={p.key}>
                            {p.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                )}
                {canStatus && (
                  <div className='space-y-2'>
                    <Label htmlFor='status'>{t('admin.schools.status')}</Label>
                    <Select value={chosenStatus} onValueChange={setStatus}>
                      <SelectTrigger id='status' className='w-full'>
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        {SETTABLE.map((s) => (
                          <SelectItem key={s} value={s}>
                            {t(`admin.status.${s}`)}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                )}
                {closing && (
                  <>
                    <p className='text-sm text-destructive'>
                      {t('tools.retention.closeWarning')}
                    </p>
                    <KeepDaysSelect value={keep} onChange={setKeep} />
                    <div className='space-y-2'>
                      <Label htmlFor='close-code'>
                        {t('tools.retention.typeCode', { code: data.code })}
                      </Label>
                      <Input
                        id='close-code'
                        value={confirmCode}
                        onChange={(e) => setConfirmCode(e.target.value)}
                      />
                    </div>
                  </>
                )}
                <div className='space-y-2'>
                  <Label htmlFor='reason'>{t('admin.school.reason')}</Label>
                  <Textarea
                    id='reason'
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                    placeholder={t('admin.school.reasonHint')}
                    maxLength={500}
                  />
                </div>
                <Button
                  onClick={() => void save()}
                  disabled={
                    !changed ||
                    !closeConfirmed ||
                    reason.trim().length < 3 ||
                    saving
                  }
                >
                  {t('app.save')}
                </Button>
              </CardContent>
            </Card>
          )}

          {platformCan(me, 'maintenance.manage') &&
            data.status !== 'closed' && (
              <Card className='min-w-0'>
                <CardHeader>
                  <CardTitle>{t('tools.maintenance.school')}</CardTitle>
                </CardHeader>
                <CardContent>
                  <MaintenanceForm
                    key={JSON.stringify(data.maintenance)}
                    current={data.maintenance}
                    url={`/platform/schools/${id}/maintenance`}
                    onSaved={refresh}
                  />
                </CardContent>
              </Card>
            )}

          {canStatus && data.status === 'closed' && (
            <RetentionCard
              key={data.delete_data_on ?? 'keep'}
              school={id}
              deleteOn={data.delete_data_on}
              deleted={data.data_deleted}
              onSaved={refresh}
            />
          )}

          {platformCan(me, 'billing.manage') && (
            <AdminSchoolBilling
              school={id}
              plans={plans.data?.by_plan ?? []}
              demo={data.is_demo}
            />
          )}

          {platformCan(me, 'schools.credits') && <AdminCredits school={id} />}

          {canSwitch && data.features.length > 0 && (
            <Card className='lg:col-span-2'>
              <CardHeader>
                <CardTitle>{t('admin.school.switches')}</CardTitle>
              </CardHeader>
              <CardContent>
                <ul className='divide-y'>
                  {data.features.map((f) => (
                    <li
                      key={f.key}
                      className='flex flex-wrap items-center justify-between gap-2 py-2'
                    >
                      <div>
                        <p className='font-medium'>{f.module}</p>
                        <p className='text-xs text-muted-foreground'>
                          {f.key} ·{' '}
                          {f.enabled
                            ? t('admin.switch.on')
                            : t('admin.switch.off')}
                        </p>
                      </div>
                      {f.core ? (
                        <Badge variant='secondary'>
                          {t('admin.features.alwaysOn')}
                        </Badge>
                      ) : (
                        <SwitchSelect
                          value={f.school_switch}
                          defaultOn
                          label={f.key}
                          onChange={(v) => void setSwitch(f.key, v)}
                        />
                      )}
                    </li>
                  ))}
                </ul>
              </CardContent>
            </Card>
          )}
        </div>
      )}
    </AdminPage>
  )
}
