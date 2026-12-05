import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, get, getBlob, patch, post, put } from '@/lib/api'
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
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { AdminPage } from './admin-page'
import { adminDate, adminDay } from './format'
import { KEEP_DAYS, type MaintenanceState, keepDaysValue } from './tools-data'

/** "2026-12-10T21:00" for a datetime-local box, in this computer's time. */
function localInput(date: Date): string {
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

function errorText(e: unknown, fallback: string): string {
  return e instanceof ApiError ? e.message : fallback
}

/** Maintenance form, for all schools or one school (D171). */
export function MaintenanceForm({
  current,
  url,
  onSaved,
}: {
  current: MaintenanceState | null
  url: string
  onSaved: () => Promise<unknown>
}) {
  const { t } = useTranslation()
  const [message, setMessage] = useState(current?.message ?? '')
  const [until, setUntil] = useState(() =>
    current?.until
      ? localInput(new Date(current.until))
      : localInput(new Date(Date.now() + 2 * 3600_000))
  )
  const [saving, setSaving] = useState(false)

  async function save(on: boolean) {
    setSaving(true)
    try {
      await put(
        url,
        on
          ? {
              on: true,
              message: message.trim(),
              until: new Date(until).toISOString(),
            }
          : { on: false }
      )
      toast.success(t('app.saved'))
      await onSaved()
    } catch (e) {
      toast.error(errorText(e, t('app.error')))
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className='space-y-4'>
      <p className='text-sm'>
        {current ? (
          <Badge variant='destructive'>{t('tools.maintenance.on')}</Badge>
        ) : (
          <Badge variant='outline'>{t('tools.maintenance.off')}</Badge>
        )}
      </p>
      <div className='space-y-2'>
        <Label htmlFor={`${url}-message`}>
          {t('tools.maintenance.message')}
        </Label>
        <Textarea
          id={`${url}-message`}
          value={message}
          maxLength={300}
          placeholder={t('tools.maintenance.messageHint')}
          onChange={(e) => setMessage(e.target.value)}
        />
      </div>
      <div className='space-y-2'>
        <Label htmlFor={`${url}-until`}>{t('tools.maintenance.until')}</Label>
        <Input
          id={`${url}-until`}
          type='datetime-local'
          className='w-60'
          value={until}
          onChange={(e) => setUntil(e.target.value)}
        />
      </div>
      <div className='flex flex-wrap gap-2'>
        <Button
          onClick={() => void save(true)}
          disabled={saving || message.trim().length < 5 || until === ''}
        >
          {current
            ? t('tools.maintenance.update')
            : t('tools.maintenance.start')}
        </Button>
        {current && (
          <Button
            variant='outline'
            onClick={() => void save(false)}
            disabled={saving}
          >
            {t('tools.maintenance.stop')}
          </Button>
        )}
      </div>
    </div>
  )
}

export function AdminMaintenance() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const state = useQuery({
    queryKey: ['platform', 'maintenance'],
    queryFn: () =>
      get<{ all: MaintenanceState | null }>('/platform/maintenance'),
  })

  return (
    <AdminPage
      title={t('tools.maintenance.title')}
      description={t('tools.maintenance.desc')}
    >
      <Card className='max-w-xl'>
        <CardHeader>
          <CardTitle>{t('tools.maintenance.all')}</CardTitle>
        </CardHeader>
        <CardContent>
          {state.data ? (
            <MaintenanceForm
              key={JSON.stringify(state.data.all)}
              current={state.data.all}
              url='/platform/maintenance'
              onSaved={() =>
                client.invalidateQueries({
                  queryKey: ['platform', 'maintenance'],
                })
              }
            />
          ) : (
            <p role='status'>{t('app.loading')}</p>
          )}
        </CardContent>
      </Card>
    </AdminPage>
  )
}

/** D170: when a closed school's data is deleted; can be changed or kept. */
export function RetentionCard({
  school,
  deleteOn,
  deleted,
  onSaved,
}: {
  school: string
  deleteOn: string | null
  deleted: boolean
  onSaved: () => Promise<unknown>
}) {
  const { t } = useTranslation()
  const [day, setDay] = useState(deleteOn ?? '')
  const [reason, setReason] = useState('')
  const [saving, setSaving] = useState(false)

  async function save(keep: boolean) {
    setSaving(true)
    try {
      await put(`/platform/schools/${school}/retention`, {
        delete_data_on: keep ? null : day,
        reason: reason.trim(),
      })
      toast.success(t('app.saved'))
      setReason('')
      await onSaved()
    } catch (e) {
      toast.error(errorText(e, t('app.error')))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Card className='min-w-0'>
      <CardHeader>
        <CardTitle>{t('tools.retention.title')}</CardTitle>
      </CardHeader>
      <CardContent className='space-y-4'>
        <p className='text-sm'>
          {deleted
            ? t('tools.retention.deleted')
            : deleteOn
              ? t('tools.retention.on', { date: adminDay(deleteOn) })
              : t('tools.retention.kept')}
        </p>
        {!deleted && (
          <>
            <div className='space-y-2'>
              <Label htmlFor='retention-day'>{t('tools.retention.day')}</Label>
              <Input
                id='retention-day'
                type='date'
                className='w-48'
                value={day}
                onChange={(e) => setDay(e.target.value)}
              />
            </div>
            <div className='space-y-2'>
              <Label htmlFor='retention-reason'>
                {t('admin.school.reason')}
              </Label>
              <Textarea
                id='retention-reason'
                value={reason}
                maxLength={500}
                onChange={(e) => setReason(e.target.value)}
              />
            </div>
            <div className='flex flex-wrap gap-2'>
              <Button
                onClick={() => void save(false)}
                disabled={saving || day === '' || reason.trim().length < 3}
              >
                {t('tools.retention.set')}
              </Button>
              <Button
                variant='outline'
                onClick={() => void save(true)}
                disabled={saving || reason.trim().length < 3}
              >
                {t('tools.retention.keep')}
              </Button>
            </div>
          </>
        )}
      </CardContent>
    </Card>
  )
}

export function KeepDaysSelect({
  value,
  onChange,
}: {
  value: string
  onChange: (value: string) => void
}) {
  const { t } = useTranslation()
  return (
    <div className='space-y-2'>
      <Label htmlFor='keep-days'>{t('tools.retention.keepFor')}</Label>
      <Select value={value} onValueChange={onChange}>
        <SelectTrigger id='keep-days' className='w-full'>
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          {KEEP_DAYS.map((d) => (
            <SelectItem key={d} value={String(d)}>
              {t('tools.retention.days', { count: d })}
            </SelectItem>
          ))}
          <SelectItem value='forever'>
            {t('tools.retention.forever')}
          </SelectItem>
        </SelectContent>
      </Select>
    </div>
  )
}

interface Closure {
  id: string
  school: { id: string; name: string; code: string; status: string } | null
  by: { name: string; email: string | null } | null
  reason: string
  status: 'open' | 'approved' | 'declined' | 'withdrawn'
  created_at: string
}

export function AdminClosures() {
  const { t } = useTranslation()
  const [status, setStatus] = useState('open')
  const rows = useQuery({
    queryKey: ['platform', 'closures', status],
    queryFn: () =>
      get<{ data: Closure[] }>(
        `/platform/closures${status === 'all' ? '' : `?status=${status}`}`
      ),
  })

  return (
    <AdminPage
      title={t('tools.closures.title')}
      description={t('tools.closures.desc')}
    >
      <Select value={status} onValueChange={setStatus}>
        <SelectTrigger className='w-40' aria-label={t('admin.schools.status')}>
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          {['open', 'approved', 'declined', 'withdrawn', 'all'].map((s) => (
            <SelectItem key={s} value={s}>
              {t(`tools.closures.status.${s}`)}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
      {!rows.data ? (
        <p role='status'>{t('app.loading')}</p>
      ) : rows.data.data.length === 0 ? (
        <p className='text-sm text-muted-foreground'>
          {t('tools.closures.empty')}
        </p>
      ) : (
        <ul className='divide-y rounded-md border'>
          {rows.data.data.map((r) => (
            <ClosureRow key={r.id} row={r} />
          ))}
        </ul>
      )}
    </AdminPage>
  )
}

function ClosureRow({ row }: { row: Closure }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [keep, setKeep] = useState('90')
  const [reason, setReason] = useState('')
  const [saving, setSaving] = useState(false)

  async function answer(decision: 'approve' | 'decline') {
    setSaving(true)
    try {
      await post(`/platform/closures/${row.id}`, {
        decision,
        reason: reason.trim(),
        ...(decision === 'approve' ? { keep_days: keepDaysValue(keep) } : {}),
      })
      toast.success(t('app.saved'))
      await client.invalidateQueries({ queryKey: ['platform'] })
    } catch (e) {
      toast.error(errorText(e, t('app.error')))
    } finally {
      setSaving(false)
    }
  }

  return (
    <li className='space-y-3 p-3'>
      <div className='flex flex-wrap items-center justify-between gap-2'>
        {row.school && (
          <Link
            to='/admin/schools/$id'
            params={{ id: row.school.id }}
            className='font-medium underline-offset-4 hover:underline'
          >
            {row.school.name} ({row.school.code})
          </Link>
        )}
        <Badge variant='outline'>
          {t(`tools.closures.status.${row.status}`)}
        </Badge>
      </div>
      <p className='text-sm break-words whitespace-pre-line'>{row.reason}</p>
      <p className='text-sm text-muted-foreground'>
        {row.by?.name ?? '—'}
        {row.by?.email ? ` <${row.by.email}>` : ''} ·{' '}
        {adminDate(row.created_at)}
      </p>
      {row.status === 'open' && (
        <div className='grid grid-cols-1 gap-3 sm:grid-cols-2'>
          <KeepDaysSelect value={keep} onChange={setKeep} />
          <div className='space-y-2'>
            <Label htmlFor={`closure-${row.id}`}>
              {t('admin.school.reason')}
            </Label>
            <Input
              id={`closure-${row.id}`}
              value={reason}
              maxLength={500}
              onChange={(e) => setReason(e.target.value)}
            />
          </div>
          <div className='flex flex-wrap gap-2 sm:col-span-2'>
            <Button
              variant='destructive'
              onClick={() => void answer('approve')}
              disabled={saving || reason.trim().length < 3}
            >
              {t('tools.closures.approve')}
            </Button>
            <Button
              variant='outline'
              onClick={() => void answer('decline')}
              disabled={saving || reason.trim().length < 3}
            >
              {t('tools.closures.decline')}
            </Button>
          </div>
        </div>
      )}
    </li>
  )
}

interface Feedback {
  id: string
  school: { id: string; name: string; code: string } | null
  by: { name: string; email: string | null } | null
  kind: 'bug' | 'idea' | 'other'
  message: string
  page: string | null
  user_agent: string | null
  screenshot: boolean
  status: 'new' | 'seen' | 'done'
  created_at: string
}

export function AdminFeedback() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [status, setStatus] = useState('new')
  const [shot, setShot] = useState<{ id: string; url: string } | null>(null)
  const rows = useQuery({
    queryKey: ['platform', 'feedback', status],
    queryFn: () =>
      get<{ data: Feedback[] }>(
        `/platform/feedback${status === 'all' ? '' : `?status=${status}`}`
      ),
  })

  async function setRowStatus(id: string, value: string) {
    try {
      await patch(`/platform/feedback/${id}`, { status: value })
      await client.invalidateQueries({ queryKey: ['platform', 'feedback'] })
    } catch (e) {
      toast.error(errorText(e, t('app.error')))
    }
  }

  async function showShot(id: string) {
    try {
      const blob = await getBlob(`/platform/feedback/${id}/screenshot`)
      if (shot) URL.revokeObjectURL(shot.url)
      setShot({ id, url: URL.createObjectURL(blob) })
    } catch (e) {
      toast.error(errorText(e, t('app.error')))
    }
  }

  return (
    <AdminPage
      title={t('tools.feedback.title')}
      description={t('tools.feedback.desc')}
    >
      <Select value={status} onValueChange={setStatus}>
        <SelectTrigger className='w-40' aria-label={t('admin.schools.status')}>
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          {['new', 'seen', 'done', 'all'].map((s) => (
            <SelectItem key={s} value={s}>
              {t(`tools.feedback.status.${s}`)}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
      {!rows.data ? (
        <p role='status'>{t('app.loading')}</p>
      ) : rows.data.data.length === 0 ? (
        <p className='text-sm text-muted-foreground'>
          {t('tools.feedback.empty')}
        </p>
      ) : (
        <ul className='divide-y rounded-md border'>
          {rows.data.data.map((r) => (
            <li key={r.id} className='space-y-2 p-3'>
              <div className='flex flex-wrap items-center justify-between gap-2'>
                <p className='font-medium'>
                  <Badge
                    variant={r.kind === 'bug' ? 'destructive' : 'secondary'}
                  >
                    {t(`feedback.kinds.${r.kind}`)}
                  </Badge>{' '}
                  {r.school?.name ?? '—'}
                </p>
                <Select
                  value={r.status}
                  onValueChange={(v) => void setRowStatus(r.id, v)}
                >
                  <SelectTrigger
                    className='w-32'
                    aria-label={t('tools.feedback.statusOf', {
                      id: r.id.slice(-6),
                    })}
                  >
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {['new', 'seen', 'done'].map((s) => (
                      <SelectItem key={s} value={s}>
                        {t(`tools.feedback.status.${s}`)}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <p className='text-sm break-words whitespace-pre-line'>
                {r.message}
              </p>
              <p className='text-sm break-words text-muted-foreground'>
                {r.by?.name ?? '—'}
                {r.by?.email ? ` <${r.by.email}>` : ''} · {r.page ?? '—'} ·{' '}
                {adminDate(r.created_at)}
              </p>
              {r.screenshot &&
                (shot?.id === r.id ? (
                  <img
                    src={shot.url}
                    alt={t('tools.feedback.screenshot')}
                    className='max-h-96 max-w-full rounded-md border'
                  />
                ) : (
                  <Button
                    size='sm'
                    variant='outline'
                    onClick={() => void showShot(r.id)}
                  >
                    {t('tools.feedback.showScreenshot')}
                  </Button>
                ))}
            </li>
          ))}
        </ul>
      )}
    </AdminPage>
  )
}

interface Post {
  id: string
  title: string
  body: string
  audience: 'everyone' | 'staff' | 'owners'
  published_at: string | null
}

export function AdminWhatsNew() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [editing, setEditing] = useState<Post | 'new' | null>(null)
  const posts = useQuery({
    queryKey: ['platform', 'whats-new'],
    queryFn: () => get<{ data: Post[] }>('/platform/whats-new'),
  })

  async function remove(item: Post) {
    try {
      await del(`/platform/whats-new/${item.id}`)
      toast.success(t('app.saved'))
      await client.invalidateQueries({ queryKey: ['platform', 'whats-new'] })
    } catch (e) {
      toast.error(errorText(e, t('app.error')))
    }
  }

  return (
    <AdminPage
      title={t('tools.posts.title')}
      description={t('tools.posts.desc')}
      actions={
        <Button onClick={() => setEditing('new')}>
          {t('tools.posts.new')}
        </Button>
      }
    >
      {editing && (
        <PostForm
          key={editing === 'new' ? 'new' : editing.id}
          existing={editing === 'new' ? null : editing}
          onDone={async () => {
            setEditing(null)
            await client.invalidateQueries({
              queryKey: ['platform', 'whats-new'],
            })
          }}
          onCancel={() => setEditing(null)}
        />
      )}
      {!posts.data ? (
        <p role='status'>{t('app.loading')}</p>
      ) : posts.data.data.length === 0 ? (
        <p className='text-sm text-muted-foreground'>
          {t('tools.posts.empty')}
        </p>
      ) : (
        <ul className='divide-y rounded-md border'>
          {posts.data.data.map((p) => (
            <li
              key={p.id}
              className='flex flex-wrap items-start justify-between gap-2 p-3'
            >
              <div className='min-w-0'>
                <p className='font-medium'>
                  {p.title}{' '}
                  <Badge variant='outline'>
                    {t(`tools.posts.audience.${p.audience}`)}
                  </Badge>
                </p>
                <p className='text-sm text-muted-foreground'>
                  {p.published_at
                    ? adminDate(p.published_at)
                    : t('tools.posts.draft')}
                </p>
              </div>
              <div className='flex gap-2'>
                <Button
                  size='sm'
                  variant='outline'
                  onClick={() => setEditing(p)}
                >
                  {t('tools.posts.edit')}
                </Button>
                <Button
                  size='sm'
                  variant='outline'
                  aria-label={t('tools.posts.deleteName', { title: p.title })}
                  onClick={() => void remove(p)}
                >
                  {t('tools.posts.delete')}
                </Button>
              </div>
            </li>
          ))}
        </ul>
      )}
    </AdminPage>
  )
}

function PostForm({
  existing,
  onDone,
  onCancel,
}: {
  existing: Post | null
  onDone: () => Promise<void>
  onCancel: () => void
}) {
  const { t } = useTranslation()
  const [title, setTitle] = useState(existing?.title ?? '')
  const [body, setBody] = useState(existing?.body ?? '')
  const [audience, setAudience] = useState<Post['audience']>(
    existing?.audience ?? 'everyone'
  )
  const [publish, setPublish] = useState(
    existing ? existing.published_at !== null : true
  )
  const [saving, setSaving] = useState(false)

  async function save() {
    setSaving(true)
    const payload = {
      title: title.trim(),
      body: body.trim(),
      audience,
      publish,
    }
    try {
      if (existing) await put(`/platform/whats-new/${existing.id}`, payload)
      else await post('/platform/whats-new', payload)
      toast.success(t('app.saved'))
      await onDone()
    } catch (e) {
      toast.error(errorText(e, t('app.error')))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Card className='max-w-2xl'>
      <CardContent className='space-y-4 pt-6'>
        <div className='space-y-2'>
          <Label htmlFor='post-title'>{t('tools.posts.postTitle')}</Label>
          <Input
            id='post-title'
            value={title}
            maxLength={150}
            onChange={(e) => setTitle(e.target.value)}
          />
        </div>
        <div className='space-y-2'>
          <Label htmlFor='post-body'>{t('tools.posts.body')}</Label>
          <Textarea
            id='post-body'
            rows={6}
            value={body}
            maxLength={5000}
            onChange={(e) => setBody(e.target.value)}
          />
        </div>
        <div className='flex flex-wrap items-end gap-4'>
          <div className='space-y-2'>
            <Label htmlFor='post-audience'>{t('tools.posts.for')}</Label>
            <Select
              value={audience}
              onValueChange={(v) => setAudience(v as Post['audience'])}
            >
              <SelectTrigger id='post-audience' className='w-44'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {(['everyone', 'staff', 'owners'] as const).map((a) => (
                  <SelectItem key={a} value={a}>
                    {t(`tools.posts.audience.${a}`)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className='flex items-center gap-2 pb-2'>
            <Switch
              id='post-publish'
              checked={publish}
              onCheckedChange={setPublish}
            />
            <Label htmlFor='post-publish'>{t('tools.posts.publish')}</Label>
          </div>
        </div>
        <div className='flex gap-2'>
          <Button
            onClick={() => void save()}
            disabled={
              saving || title.trim().length < 3 || body.trim().length < 3
            }
          >
            {t('app.save')}
          </Button>
          <Button variant='outline' onClick={onCancel}>
            {t('app.cancel')}
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}
