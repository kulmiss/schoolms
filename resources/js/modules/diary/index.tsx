import { useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useNavigate, useSearch } from '@tanstack/react-router'
import { Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { zonedParts } from '@/lib/dates'
import { useSchoolFormat } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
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
import { diaryApi } from './api'

const NONE = 'none'
const pad = (n: number) => String(n).padStart(2, '0')

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

/** Class diary for staff: write after each lesson; leaders choose which classes families see (D160). */
export function DiaryPage() {
  const { t } = useTranslation()
  const options = useQuery({
    queryKey: ['diary', 'options'],
    queryFn: diaryApi.options,
  }).data

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('diary.title')}
          description={t('diary.description')}
        />
        {options && (
          <Tabs defaultValue='write' className='gap-4'>
            <TabsList className='max-w-full justify-start overflow-x-auto'>
              <TabsTrigger value='write'>{t('diary.tabs.write')}</TabsTrigger>
              {options.manages && (
                <TabsTrigger value='families'>
                  {t('diary.tabs.families')}
                </TabsTrigger>
              )}
            </TabsList>
            <TabsContent value='write'>
              <div className='grid gap-6'>
                <WriteForm sections={options.sections} />
                <Entries />
              </div>
            </TabsContent>
            {options.manages && (
              <TabsContent value='families'>
                <Families />
              </TabsContent>
            )}
          </Tabs>
        )}
      </Main>
    </>
  )
}

function WriteForm({
  sections,
}: {
  sections: {
    id: string
    name: string
    subjects: { id: string; name: string }[]
  }[]
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const navigate = useNavigate()
  const search = useSearch({ from: '/_authenticated/diary/' })
  const { timezone } = useSchoolFormat()
  const today = useMemo(() => {
    const p = zonedParts(new Date().toISOString(), timezone)
    return `${p.year}-${pad(p.month)}-${pad(p.day)}`
  }, [timezone])
  const [section, setSection] = useState('')
  const [subject, setSubject] = useState(NONE)
  const [day, setDay] = useState(search.date ?? today)
  const [taught, setTaught] = useState('')
  const [error, setError] = useState<string | null>(null)
  const fromLesson = search.lesson ?? null
  const subjects = sections.find((s) => s.id === section)?.subjects ?? []

  const save = async (e: React.FormEvent) => {
    e.preventDefault()
    setError(null)
    if (
      (fromLesson === null && section === '') ||
      taught.trim() === '' ||
      day === ''
    )
      return setError(t('diary.needAll'))
    try {
      await diaryApi.write({
        lesson: fromLesson,
        section: fromLesson === null ? section : null,
        subject: fromLesson === null && subject !== NONE ? subject : null,
        on_date: day,
        taught: taught.trim(),
      })
      toast.success(t('diary.saved'))
      setTaught('')
      void client.invalidateQueries({ queryKey: ['diary', 'list'] })
      if (fromLesson) void navigate({ to: '/diary', search: {} })
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t('app.error'))
    }
  }

  return (
    <form
      className='grid max-w-2xl grid-cols-1 gap-4 sm:rounded-lg sm:border sm:p-4'
      onSubmit={(e) => void save(e)}
      aria-label={t('diary.write')}
    >
      {fromLesson ? (
        <p className='text-sm font-medium'>{t('diary.fromLesson')}</p>
      ) : (
        <div className='grid grid-cols-1 gap-4 sm:grid-cols-2'>
          <div className='grid gap-2'>
            <Label htmlFor='diary-class'>{t('diary.class')}</Label>
            <Select
              value={section}
              onValueChange={(s) => {
                setSection(s)
                setSubject(NONE)
              }}
            >
              <SelectTrigger id='diary-class' className='w-full'>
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
            <Label htmlFor='diary-subject'>{t('diary.subject')}</Label>
            <Select
              value={subject}
              onValueChange={setSubject}
              disabled={section === ''}
            >
              <SelectTrigger id='diary-subject' className='w-full'>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {subjects.map((s) => (
                  <SelectItem key={s.id} value={s.id}>
                    {s.name}
                  </SelectItem>
                ))}
                <SelectItem value={NONE}>{t('diary.noSubject')}</SelectItem>
              </SelectContent>
            </Select>
          </div>
        </div>
      )}
      <div className='grid gap-2'>
        <Label htmlFor='diary-day'>{t('diary.day')}</Label>
        <SchoolDateField id='diary-day' value={day} onChange={setDay} />
      </div>
      <div className='grid gap-2'>
        <Label htmlFor='diary-taught'>{t('diary.taught')}</Label>
        <Textarea
          id='diary-taught'
          value={taught}
          maxLength={2000}
          rows={3}
          onChange={(e) => setTaught(e.target.value)}
        />
      </div>
      {error && (
        <p role='alert' className='text-sm text-destructive'>
          {error}
        </p>
      )}
      <Button type='submit' className='w-fit'>
        {t('diary.save')}
      </Button>
    </form>
  )
}

function Entries() {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const list = useQuery({
    queryKey: ['diary', 'list'],
    queryFn: () => diaryApi.list(),
  }).data?.data
  const [removing, setRemoving] = useState<string | null>(null)

  if (!list) return null
  if (list.length === 0)
    return <p className='text-muted-foreground'>{t('diary.none')}</p>

  return (
    <>
      <ul className='grid gap-2' aria-label={t('diary.title')}>
        {list.map((e) => (
          <li
            key={e.id}
            className='grid min-w-0 gap-1 rounded-md border px-3 py-2'
          >
            <p className='text-sm [overflow-wrap:anywhere] text-muted-foreground'>
              {[
                dates.day(e.on_date),
                e.section,
                e.subject,
                e.lesson,
                e.by ? t('diary.by', { name: e.by }) : null,
              ]
                .filter(Boolean)
                .join(' · ')}
            </p>
            <p className='[overflow-wrap:anywhere] whitespace-pre-line'>
              {e.taught}
            </p>
            {e.can_change && (
              <Button
                size='sm'
                variant='outline'
                className='w-fit'
                onClick={() => setRemoving(e.id)}
              >
                <Trash2 aria-hidden /> {t('diary.remove')}
              </Button>
            )}
          </li>
        ))}
      </ul>
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(o) => !o && setRemoving(null)}
        title={t('diary.removeTitle')}
        desc={t('diary.removeDesc')}
        destructive
        confirmText={t('diary.remove')}
        handleConfirm={() => {
          if (!removing) return
          diaryApi
            .remove(removing)
            .then(() => {
              setRemoving(null)
              void client.invalidateQueries({ queryKey: ['diary', 'list'] })
            })
            .catch((err: unknown) => failed(err, t('app.error')))
        }}
      />
    </>
  )
}

function Families() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const classes = useQuery({
    queryKey: ['diary', 'visibility'],
    queryFn: diaryApi.visibility,
  }).data?.data

  if (!classes) return null

  const toggle = (id: string, on: boolean) => {
    const next = classes
      .filter((c) => (c.id === id ? on : c.visible))
      .map((c) => c.id)
    diaryApi
      .saveVisibility(next)
      .then((r) => {
        client.setQueryData(['diary', 'visibility'], r)
        toast.success(t('diary.families.saved'))
      })
      .catch((err: unknown) => failed(err, t('app.error')))
  }

  return (
    <div className='grid max-w-xl gap-3'>
      <p className='text-sm text-muted-foreground'>
        {t('diary.families.help')}
      </p>
      <div
        className='grid grid-cols-1 gap-2 sm:grid-cols-2'
        role='group'
        aria-label={t('diary.tabs.families')}
      >
        {classes.map((c) => (
          <label key={c.id} className='flex items-center gap-2 text-sm'>
            <Checkbox
              checked={c.visible}
              onCheckedChange={(on) => toggle(c.id, on === true)}
            />
            {c.name}
          </label>
        ))}
      </div>
    </div>
  )
}
