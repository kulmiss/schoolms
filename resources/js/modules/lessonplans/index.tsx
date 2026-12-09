import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Send, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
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
import { Switch } from '@/components/ui/switch'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Textarea } from '@/components/ui/textarea'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { SchoolDateField } from '@/components/school-date-field'
import { type Plan, type PlanStatus, plansApi } from './api'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

const FIELDS = ['objectives', 'activities', 'resources', 'assessment'] as const

/** Lesson plans: mine, and everyone's for reviewers; approval is a school switch (D159). */
export function LessonPlansPage() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const options = useQuery({
    queryKey: ['plans', 'options'],
    queryFn: plansApi.options,
  }).data
  const [editing, setEditing] = useState<Plan | 'new' | null>(null)

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <div className='flex flex-wrap items-start justify-between gap-3'>
          <PageTitle
            title={t('lessonplans.title')}
            description={t('lessonplans.description')}
          />
          <Button onClick={() => setEditing('new')}>
            <Plus aria-hidden /> {t('lessonplans.new')}
          </Button>
        </div>
        {options?.reviews && (
          <label className='flex items-center gap-3 text-sm'>
            <Switch
              checked={options.approval}
              aria-label={t('lessonplans.approvalSwitch')}
              onCheckedChange={(on) =>
                plansApi
                  .saveSettings(on)
                  .then(
                    () => void client.invalidateQueries({ queryKey: ['plans'] })
                  )
                  .catch((err: unknown) => failed(err, t('app.error')))
              }
            />
            {t('lessonplans.approvalSwitch')}
          </label>
        )}
        {options && (
          <Tabs defaultValue='mine' className='gap-4'>
            <TabsList className='max-w-full justify-start overflow-x-auto'>
              <TabsTrigger value='mine'>
                {t('lessonplans.tabs.mine')}
              </TabsTrigger>
              {options.reviews && (
                <TabsTrigger value='all'>
                  {t('lessonplans.tabs.all')}
                </TabsTrigger>
              )}
            </TabsList>
            <TabsContent value='mine'>
              <PlanList
                all={false}
                approval={options.approval}
                onEdit={setEditing}
              />
            </TabsContent>
            {options.reviews && (
              <TabsContent value='all'>
                <PlanList all approval={options.approval} onEdit={setEditing} />
              </TabsContent>
            )}
          </Tabs>
        )}
        {editing && options && (
          <PlanDialog
            plan={editing === 'new' ? null : editing}
            sections={options.sections}
            thisWeek={options.this_week}
            onClose={() => setEditing(null)}
          />
        )}
      </Main>
    </>
  )
}

function PlanList({
  all,
  approval,
  onEdit,
}: {
  all: boolean
  approval: boolean
  onEdit: (p: Plan) => void
}) {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const [status, setStatus] = useState<PlanStatus | 'all'>(
    all && approval ? 'submitted' : 'all'
  )
  const [removing, setRemoving] = useState<string | null>(null)
  const [reviewing, setReviewing] = useState<Plan | null>(null)
  const list = useQuery({
    queryKey: ['plans', 'list', all, status],
    queryFn: () => plansApi.list(all, status),
  }).data?.data
  const refresh = () => client.invalidateQueries({ queryKey: ['plans'] })
  const label = all ? t('lessonplans.tabs.all') : t('lessonplans.tabs.mine')

  return (
    <div className='grid gap-3'>
      {approval && (
        <div
          className='flex flex-wrap gap-2'
          role='group'
          aria-label={`${label} · ${t('lessonplans.filter.all')}`}
        >
          {(['all', 'submitted', 'approved', 'returned'] as const).map((s) => (
            <Button
              key={s}
              size='sm'
              variant={status === s ? 'default' : 'outline'}
              aria-pressed={status === s}
              onClick={() => setStatus(s)}
            >
              {t(`lessonplans.filter.${s}`)}
            </Button>
          ))}
        </div>
      )}
      {list?.length === 0 && (
        <p className='text-muted-foreground'>{t('lessonplans.none')}</p>
      )}
      {list && list.length > 0 && (
        <ul className='grid gap-3' aria-label={label}>
          {list.map((p) => (
            <li key={p.id} className='grid min-w-0 gap-1 rounded-lg border p-3'>
              <div className='flex flex-wrap items-start justify-between gap-2'>
                <p className='font-medium [overflow-wrap:anywhere]'>
                  {p.topic}
                </p>
                {approval && (
                  <Badge
                    variant={p.status === 'approved' ? 'default' : 'secondary'}
                  >
                    {t(`lessonplans.status.${p.status}`)}
                  </Badge>
                )}
              </div>
              <p className='text-sm [overflow-wrap:anywhere] text-muted-foreground'>
                {[
                  p.section,
                  p.subject,
                  t('lessonplans.week', { date: dates.day(p.week_of) }),
                  all ? t('lessonplans.by', { name: p.by ?? '' }) : null,
                ]
                  .filter(Boolean)
                  .join(' · ')}
              </p>
              {FIELDS.map((f) =>
                p[f] ? (
                  <p
                    key={f}
                    className='text-sm [overflow-wrap:anywhere] whitespace-pre-line'
                  >
                    <span className='font-medium'>
                      {t(`lessonplans.fields.${f}`)}:
                    </span>{' '}
                    {p[f]}
                  </p>
                ) : null
              )}
              {p.review_note && (
                <p className='text-sm [overflow-wrap:anywhere] text-muted-foreground'>
                  {t('lessonplans.reviewNote', {
                    name: p.reviewed_by ?? '',
                    note: p.review_note,
                  })}
                </p>
              )}
              <div className='flex flex-wrap gap-2'>
                {p.own && (
                  <Button size='sm' variant='outline' onClick={() => onEdit(p)}>
                    <Pencil aria-hidden /> {t('lessonplans.edit')}
                  </Button>
                )}
                {p.own &&
                  approval &&
                  (p.status === 'draft' || p.status === 'returned') && (
                    <Button
                      size='sm'
                      onClick={() =>
                        plansApi
                          .submit(p.id)
                          .then(() => void refresh())
                          .catch((err: unknown) => failed(err, t('app.error')))
                      }
                    >
                      <Send aria-hidden /> {t('lessonplans.send')}
                    </Button>
                  )}
                {all && !p.own && p.status === 'submitted' && (
                  <Button size='sm' onClick={() => setReviewing(p)}>
                    {t('lessonplans.review')}
                  </Button>
                )}
                {(p.own || all) && (
                  <Button
                    size='sm'
                    variant='outline'
                    onClick={() => setRemoving(p.id)}
                  >
                    <Trash2 aria-hidden /> {t('lessonplans.remove')}
                  </Button>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}
      {reviewing && (
        <ReviewDialog plan={reviewing} onClose={() => setReviewing(null)} />
      )}
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(o) => !o && setRemoving(null)}
        title={t('lessonplans.removeTitle')}
        desc={t('lessonplans.removeDesc')}
        destructive
        confirmText={t('lessonplans.remove')}
        handleConfirm={() => {
          if (!removing) return
          plansApi
            .remove(removing)
            .then(() => {
              setRemoving(null)
              void refresh()
            })
            .catch((err: unknown) => failed(err, t('app.error')))
        }}
      />
    </div>
  )
}

function ReviewDialog({ plan, onClose }: { plan: Plan; onClose: () => void }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [note, setNote] = useState('')
  const [busy, setBusy] = useState(false)
  const decide = async (approve: boolean) => {
    setBusy(true)
    try {
      await plansApi.review(plan.id, approve, note.trim())
      void client.invalidateQueries({ queryKey: ['plans'] })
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
          <DialogTitle>{plan.topic}</DialogTitle>
        </DialogHeader>
        <div className='grid gap-2'>
          <Label htmlFor='plan-note'>{t('lessonplans.note')}</Label>
          <Textarea
            id='plan-note'
            value={note}
            maxLength={2000}
            rows={3}
            onChange={(e) => setNote(e.target.value)}
          />
        </div>
        <DialogFooter>
          <Button
            variant='outline'
            disabled={busy || note.trim() === ''}
            onClick={() => void decide(false)}
          >
            {t('lessonplans.return')}
          </Button>
          <Button disabled={busy} onClick={() => void decide(true)}>
            {t('lessonplans.approve')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function PlanDialog({
  plan,
  sections,
  thisWeek,
  onClose,
}: {
  plan: Plan | null
  sections: {
    id: string
    name: string
    subjects: { id: string; name: string }[]
  }[]
  thisWeek: string
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [section, setSection] = useState(plan?.section_id ?? '')
  const [subject, setSubject] = useState(plan?.subject_id ?? '')
  const [week, setWeek] = useState(plan?.week_of ?? thisWeek)
  const [topic, setTopic] = useState(plan?.topic ?? '')
  const [texts, setTexts] = useState<Record<(typeof FIELDS)[number], string>>({
    objectives: plan?.objectives ?? '',
    activities: plan?.activities ?? '',
    resources: plan?.resources ?? '',
    assessment: plan?.assessment ?? '',
  })
  const [error, setError] = useState<string | null>(null)
  const subjects = sections.find((s) => s.id === section)?.subjects ?? []
  const chosenSubject = subjects.some((s) => s.id === subject) ? subject : ''

  const save = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    if (
      section === '' ||
      chosenSubject === '' ||
      week === '' ||
      topic.trim() === ''
    )
      return setError(t('lessonplans.form.needAll'))
    const body = {
      section,
      subject: chosenSubject,
      week_of: week,
      topic: topic.trim(),
      ...texts,
    }
    try {
      if (plan) await plansApi.save(plan.id, body)
      else await plansApi.add(body)
      toast.success(t('lessonplans.form.saved'))
      void client.invalidateQueries({ queryKey: ['plans'] })
      onClose()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-xl'>
        <DialogHeader>
          <DialogTitle>{plan ? plan.topic : t('lessonplans.new')}</DialogTitle>
        </DialogHeader>
        <form
          id='plan-form'
          className='grid gap-4'
          onSubmit={(e) => void save(e)}
        >
          <div className='grid grid-cols-1 gap-4 sm:grid-cols-2'>
            <div className='grid gap-2'>
              <Label htmlFor='plan-class'>
                {t('lessonplans.fields.class')}
              </Label>
              <Select value={section} onValueChange={setSection}>
                <SelectTrigger id='plan-class' className='w-full'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {sections.map((s) => (
                    <SelectItem key={s.id} value={s.id}>
                      {s.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className='grid gap-2'>
              <Label htmlFor='plan-subject'>
                {t('lessonplans.fields.subject')}
              </Label>
              <Select
                value={chosenSubject}
                onValueChange={setSubject}
                disabled={subjects.length === 0}
              >
                <SelectTrigger id='plan-subject' className='w-full'>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {subjects.map((s) => (
                    <SelectItem key={s.id} value={s.id}>
                      {s.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='plan-week'>{t('lessonplans.fields.week')}</Label>
            <SchoolDateField id='plan-week' value={week} onChange={setWeek} />
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='plan-topic'>{t('lessonplans.fields.topic')}</Label>
            <Input
              id='plan-topic'
              value={topic}
              maxLength={160}
              onChange={(e) => setTopic(e.target.value)}
            />
          </div>
          {FIELDS.map((f) => (
            <div key={f} className='grid gap-2'>
              <Label htmlFor={`plan-${f}`}>
                {t(`lessonplans.fields.${f}`)}
              </Label>
              <Textarea
                id={`plan-${f}`}
                value={texts[f]}
                maxLength={5000}
                rows={2}
                onChange={(e) =>
                  setTexts((all) => ({ ...all, [f]: e.target.value }))
                }
              />
            </div>
          ))}
          {error && (
            <p role='alert' className='text-sm text-destructive'>
              {error}
            </p>
          )}
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('lessonplans.form.cancel')}
          </Button>
          <Button type='submit' form='plan-form'>
            {t('lessonplans.form.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
