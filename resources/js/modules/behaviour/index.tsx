import { useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { zonedParts } from '@/lib/dates'
import { useCan, useSchoolFormat } from '@/lib/session'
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
  SelectGroup,
  SelectItem,
  SelectLabel,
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
import {
  type BehaviourKind,
  type BehaviourRow,
  behaviourApi,
  type Category,
} from './api'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

const pad = (n: number) => String(n).padStart(2, '0')

/** Behaviour for staff: records, and the school's settings for leaders (D145–D148). */
export function BehaviourPage() {
  const { t } = useTranslation()
  const can = useCan()
  const [editing, setEditing] = useState<BehaviourRow | 'new' | null>(null)

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <div className='flex flex-wrap items-start justify-between gap-3'>
          <PageTitle
            title={t('behaviour.title')}
            description={t('behaviour.description')}
          />
          <Button onClick={() => setEditing('new')}>
            <Plus aria-hidden /> {t('behaviour.new')}
          </Button>
        </div>
        {can('behaviour.manage') ? (
          <Tabs defaultValue='records' className='gap-4'>
            <TabsList className='max-w-full justify-start overflow-x-auto'>
              <TabsTrigger value='records'>
                {t('behaviour.tabs.records')}
              </TabsTrigger>
              <TabsTrigger value='settings'>
                {t('behaviour.tabs.settings')}
              </TabsTrigger>
            </TabsList>
            <TabsContent value='records'>
              <Records onEdit={setEditing} />
            </TabsContent>
            <TabsContent value='settings'>
              <SettingsTab />
            </TabsContent>
          </Tabs>
        ) : (
          <Records onEdit={setEditing} />
        )}
        {editing && (
          <RecordDialog
            record={editing === 'new' ? null : editing}
            onClose={() => setEditing(null)}
          />
        )}
      </Main>
    </>
  )
}

function Records({ onEdit }: { onEdit: (r: BehaviourRow) => void }) {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const [kind, setKind] = useState<BehaviourKind | 'all'>('all')
  const [pages, setPages] = useState(1)
  const [removing, setRemoving] = useState<string | null>(null)
  const loaded = useQuery({
    queryKey: ['behaviour', 'list', kind, pages],
    queryFn: async () => {
      const all: BehaviourRow[] = []
      let more = false
      for (let page = 1; page <= pages; page++) {
        const part = await behaviourApi.list(page, kind)
        all.push(...part.data)
        more = part.more
      }
      return { more, data: all }
    },
  }).data

  return (
    <div className='grid gap-3'>
      <div
        className='flex flex-wrap gap-2'
        role='group'
        aria-label={t('behaviour.title')}
      >
        {(['all', 'merit', 'incident'] as const).map((k) => (
          <Button
            key={k}
            size='sm'
            variant={kind === k ? 'default' : 'outline'}
            aria-pressed={kind === k}
            onClick={() => {
              setKind(k)
              setPages(1)
            }}
          >
            {t(`behaviour.filter.${k}`)}
          </Button>
        ))}
      </div>
      {loaded?.data.length === 0 && (
        <p className='text-muted-foreground'>{t('behaviour.none')}</p>
      )}
      {loaded && loaded.data.length > 0 && (
        <ul className='grid gap-3' aria-label={t('behaviour.tabs.records')}>
          {loaded.data.map((r) => (
            <li key={r.id} className='grid min-w-0 gap-1 rounded-lg border p-3'>
              <div className='flex flex-wrap items-start justify-between gap-2'>
                <p className='font-medium [overflow-wrap:anywhere]'>
                  {r.student} · {r.category}
                </p>
                <Badge variant={r.kind === 'merit' ? 'default' : 'secondary'}>
                  {t(`behaviour.kinds.${r.kind}`)}
                </Badge>
              </div>
              <p className='text-sm text-muted-foreground'>
                {[
                  dates.day(r.happened_on),
                  r.by ? t('behaviour.by', { name: r.by }) : null,
                  r.shared ? t('behaviour.shared') : t('behaviour.notShared'),
                  r.told ? t('behaviour.told') : null,
                ]
                  .filter(Boolean)
                  .join(' · ')}
              </p>
              {r.details && (
                <p className='text-sm [overflow-wrap:anywhere] whitespace-pre-line'>
                  {r.details}
                </p>
              )}
              {r.staff_note && (
                <p className='text-sm [overflow-wrap:anywhere] whitespace-pre-line text-muted-foreground'>
                  {t('behaviour.staffNote', { note: r.staff_note })}
                </p>
              )}
              {r.can_change && (
                <div className='flex flex-wrap gap-2'>
                  <Button size='sm' variant='outline' onClick={() => onEdit(r)}>
                    <Pencil aria-hidden /> {t('behaviour.edit')}
                  </Button>
                  <Button
                    size='sm'
                    variant='outline'
                    onClick={() => setRemoving(r.id)}
                  >
                    <Trash2 aria-hidden /> {t('behaviour.remove')}
                  </Button>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
      {loaded?.more && (
        <Button
          variant='outline'
          className='w-fit'
          onClick={() => setPages((p) => p + 1)}
        >
          {t('behaviour.more')}
        </Button>
      )}
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(o) => !o && setRemoving(null)}
        title={t('behaviour.removeTitle')}
        desc={t('behaviour.removeDesc')}
        destructive
        confirmText={t('behaviour.remove')}
        handleConfirm={() => {
          if (!removing) return
          behaviourApi
            .remove(removing)
            .then(() => {
              setRemoving(null)
              void client.invalidateQueries({ queryKey: ['behaviour', 'list'] })
            })
            .catch((err: unknown) => failed(err, t('app.error')))
        }}
      />
    </div>
  )
}

function RecordDialog({
  record,
  onClose,
}: {
  record: BehaviourRow | null
  onClose: () => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const { timezone } = useSchoolFormat()
  const today = useMemo(() => {
    const p = zonedParts(new Date().toISOString(), timezone)
    return `${p.year}-${pad(p.month)}-${pad(p.day)}`
  }, [timezone])
  const options = useQuery({
    queryKey: ['behaviour', 'options'],
    queryFn: behaviourApi.options,
  }).data
  const [section, setSection] = useState('')
  const [students, setStudents] = useState<string[]>([])
  const [category, setCategory] = useState(record?.category_id ?? '')
  const [day, setDay] = useState(record?.happened_on ?? today)
  const [details, setDetails] = useState(record?.details ?? '')
  const [note, setNote] = useState(record?.staff_note ?? '')
  const [shared, setShared] = useState(record?.shared ?? true)
  const [tell, setTell] = useState(record?.tell_parents ?? true)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const pupils = useQuery({
    queryKey: ['behaviour', 'students', section],
    queryFn: () => behaviourApi.students(section),
    enabled: section !== '' && record === null,
  }).data?.data
  const tellAllowed = options?.tell_parents === true
  // An old record may use a category the school has since hidden.
  const categories: Category[] = [
    ...(options?.categories ?? []),
    ...(record?.category_id &&
    !options?.categories.some((c) => c.id === record.category_id)
      ? [
          {
            id: record.category_id,
            kind: record.kind,
            name: record.category ?? '',
            active: false,
          },
        ]
      : []),
  ]

  const save = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    if (record === null && students.length === 0)
      return setError(t('behaviour.form.needStudents'))
    if (category === '') return setError(t('behaviour.form.needCategory'))
    if (day === '') return setError(t('behaviour.form.needDay'))
    const input = {
      category,
      happened_on: day,
      details: details.trim(),
      staff_note: note.trim(),
      shared: shared || (tellAllowed && tell),
      tell_parents: tellAllowed && tell,
    }
    setBusy(true)
    try {
      if (record) {
        await behaviourApi.save(record.id, input)
        toast.success(t('behaviour.saved', { count: 1 }))
      } else {
        const made = await behaviourApi.add(students, input)
        toast.success(t('behaviour.saved', { count: made.count }))
      }
      void client.invalidateQueries({ queryKey: ['behaviour', 'list'] })
      onClose()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90vh] overflow-y-auto sm:max-w-xl'>
        <DialogHeader>
          <DialogTitle>
            {record ? `${record.student ?? ''}` : t('behaviour.new')}
          </DialogTitle>
        </DialogHeader>
        <form
          id='behaviour-form'
          className='grid gap-4'
          onSubmit={(e) => void save(e)}
        >
          {record === null && (
            <>
              <div className='grid gap-2'>
                <Label htmlFor='behaviour-class'>
                  {t('behaviour.form.class')}
                </Label>
                <Select
                  value={section}
                  onValueChange={(s) => {
                    setSection(s)
                    setStudents([])
                  }}
                >
                  <SelectTrigger id='behaviour-class' className='w-full'>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {options?.sections.map((s) => (
                      <SelectItem key={s.id} value={s.id}>
                        {s.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              {pupils && (
                <fieldset className='grid gap-2'>
                  <legend className='mb-2 text-sm font-medium'>
                    {t('behaviour.form.students')}
                  </legend>
                  {pupils.length === 0 && (
                    <p className='text-sm text-muted-foreground'>
                      {t('behaviour.form.noStudents')}
                    </p>
                  )}
                  <div className='grid grid-cols-1 gap-2 sm:grid-cols-2'>
                    {pupils.map((p) => (
                      <label
                        key={p.id}
                        className='flex min-w-0 items-center gap-2 text-sm'
                      >
                        <Checkbox
                          checked={students.includes(p.id)}
                          onCheckedChange={(c) =>
                            setStudents((list) =>
                              c === true
                                ? [...list, p.id]
                                : list.filter((x) => x !== p.id)
                            )
                          }
                        />
                        <span className='[overflow-wrap:anywhere]'>
                          {p.name}
                        </span>
                      </label>
                    ))}
                  </div>
                </fieldset>
              )}
            </>
          )}
          <div className='grid gap-2'>
            <Label htmlFor='behaviour-category'>
              {t('behaviour.form.category')}
            </Label>
            <Select value={category} onValueChange={setCategory}>
              <SelectTrigger id='behaviour-category' className='w-full'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {(['merit', 'incident'] as const).map((k) => (
                  <SelectGroup key={k}>
                    <SelectLabel>{t(`behaviour.filter.${k}`)}</SelectLabel>
                    {categories
                      .filter((c) => c.kind === k)
                      .map((c) => (
                        <SelectItem key={c.id} value={c.id}>
                          {c.name}
                        </SelectItem>
                      ))}
                  </SelectGroup>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='behaviour-day'>{t('behaviour.form.day')}</Label>
            <SchoolDateField id='behaviour-day' value={day} onChange={setDay} />
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='behaviour-details'>
              {t('behaviour.form.details')}
            </Label>
            <Textarea
              id='behaviour-details'
              value={details}
              maxLength={2000}
              rows={3}
              onChange={(e) => setDetails(e.target.value)}
            />
          </div>
          <div className='grid gap-2'>
            <Label htmlFor='behaviour-note'>
              {t('behaviour.form.staffNote')}
            </Label>
            <Textarea
              id='behaviour-note'
              value={note}
              maxLength={2000}
              rows={2}
              onChange={(e) => setNote(e.target.value)}
            />
          </div>
          <label className='flex items-start gap-2 text-sm'>
            <Checkbox
              className='mt-0.5'
              checked={shared || (tellAllowed && tell)}
              disabled={tellAllowed && tell}
              onCheckedChange={(c) => setShared(c === true)}
            />
            {t('behaviour.form.share')}
          </label>
          {tellAllowed && (
            <label className='flex items-center gap-2 text-sm'>
              <Checkbox
                checked={tell}
                onCheckedChange={(c) => setTell(c === true)}
              />
              {t('behaviour.form.tell')}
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
            {t('behaviour.form.cancel')}
          </Button>
          <Button type='submit' form='behaviour-form' disabled={busy}>
            {t('behaviour.form.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** Telling parents on/off, and the category list (behaviour.manage). */
function SettingsTab() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const tell = useQuery({
    queryKey: ['behaviour', 'settings'],
    queryFn: behaviourApi.settings,
  }).data?.tell_parents
  const list = useQuery({
    queryKey: ['behaviour', 'categories'],
    queryFn: behaviourApi.categories,
  }).data?.data
  const [kind, setKind] = useState<BehaviourKind>('merit')
  const [name, setName] = useState('')
  const [renaming, setRenaming] = useState<Category | null>(null)
  const refresh = () => client.invalidateQueries({ queryKey: ['behaviour'] })
  const change = (c: Category, newName: string, active: boolean) =>
    behaviourApi
      .saveCategory(c.id, newName, active)
      .then(() => {
        setRenaming(null)
        void refresh()
      })
      .catch((err: unknown) => failed(err, t('app.error')))

  return (
    <div className='grid max-w-2xl gap-6'>
      {tell !== undefined && (
        <div className='grid gap-1 rounded-lg border p-3'>
          <label className='flex items-center gap-3 text-sm'>
            <Switch
              checked={tell}
              aria-label={t('behaviour.settings.tell')}
              onCheckedChange={(on) =>
                behaviourApi
                  .saveSettings(on)
                  .then(() => {
                    toast.success(t('behaviour.settings.saved'))
                    void refresh()
                  })
                  .catch((err: unknown) => failed(err, t('app.error')))
              }
            />
            {t('behaviour.settings.tell')}
          </label>
          <p className='text-xs text-muted-foreground'>
            {t('behaviour.settings.tellHelp')}
          </p>
        </div>
      )}
      <section
        className='grid gap-3'
        aria-label={t('behaviour.settings.categories')}
      >
        <h2 className='font-medium'>{t('behaviour.settings.categories')}</h2>
        {(['merit', 'incident'] as const).map((k) => (
          <div key={k} className='grid gap-2'>
            <h3 className='text-sm text-muted-foreground'>
              {t(`behaviour.filter.${k}`)}
            </h3>
            <ul className='grid gap-2'>
              {list
                ?.filter((c) => c.kind === k)
                .map((c) => (
                  <li
                    key={c.id}
                    className='flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2'
                  >
                    <span className='min-w-0 [overflow-wrap:anywhere]'>
                      {c.name}
                      {!c.active && (
                        <Badge variant='secondary' className='ms-2'>
                          {t('behaviour.settings.hidden')}
                        </Badge>
                      )}
                    </span>
                    <span className='flex gap-2'>
                      <Button
                        size='sm'
                        variant='outline'
                        onClick={() => setRenaming(c)}
                      >
                        {t('behaviour.settings.rename')}
                      </Button>
                      <Button
                        size='sm'
                        variant='outline'
                        onClick={() => void change(c, c.name, !c.active)}
                      >
                        {c.active
                          ? t('behaviour.settings.hide')
                          : t('behaviour.settings.show')}
                      </Button>
                    </span>
                  </li>
                ))}
            </ul>
          </div>
        ))}
        <form
          className='grid grid-cols-1 gap-2 sm:grid-cols-[9rem_minmax(0,1fr)_auto]'
          onSubmit={(e) => {
            e.preventDefault()
            behaviourApi
              .addCategory(kind, name)
              .then(() => {
                setName('')
                void refresh()
              })
              .catch((err: unknown) => failed(err, t('app.error')))
          }}
        >
          <Select
            value={kind}
            onValueChange={(k) => setKind(k as BehaviourKind)}
          >
            <SelectTrigger
              className='w-full'
              aria-label={t('behaviour.form.category')}
            >
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value='merit'>
                {t('behaviour.kinds.merit')}
              </SelectItem>
              <SelectItem value='incident'>
                {t('behaviour.kinds.incident')}
              </SelectItem>
            </SelectContent>
          </Select>
          <Input
            aria-label={t('behaviour.settings.newName')}
            placeholder={t('behaviour.settings.newName')}
            value={name}
            maxLength={80}
            onChange={(e) => setName(e.target.value)}
          />
          <Button type='submit' disabled={name.trim() === ''}>
            <Plus aria-hidden /> {t('behaviour.settings.add')}
          </Button>
        </form>
      </section>
      {renaming && (
        <RenameDialog
          category={renaming}
          onSave={(n) => void change(renaming, n, renaming.active)}
          onClose={() => setRenaming(null)}
        />
      )}
    </div>
  )
}

function RenameDialog({
  category,
  onSave,
  onClose,
}: {
  category: Category
  onSave: (name: string) => void
  onClose: () => void
}) {
  const { t } = useTranslation()
  const [name, setName] = useState(category.name)
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='sm:max-w-md'>
        <DialogHeader>
          <DialogTitle>{t('behaviour.settings.rename')}</DialogTitle>
        </DialogHeader>
        <form
          id='rename-form'
          onSubmit={(e) => {
            e.preventDefault()
            onSave(name)
          }}
        >
          <Input
            aria-label={t('behaviour.settings.renameLabel', {
              name: category.name,
            })}
            value={name}
            maxLength={80}
            onChange={(e) => setName(e.target.value)}
          />
        </form>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('behaviour.form.cancel')}
          </Button>
          <Button
            type='submit'
            form='rename-form'
            disabled={name.trim() === ''}
          >
            {t('behaviour.form.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
