import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, put } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { type Teaching as TeachingData } from './api'

interface ClassRow {
  id: string
  name: string
  sections: { id: string; name: string }[]
  subjects: { subject: string; name: string }[]
}

interface Pick {
  section: string
  subject: string | null
}

const ALL = '__all__'

/**
 * What a staff member teaches. Teachers see the students of these sections
 * and of the sections they are class teacher of.
 */
export function Teaching({
  id,
  canManage,
}: {
  id: string
  canManage: boolean
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const key = ['staff', 'teaching', id]
  const teaching = useQuery({
    queryKey: key,
    queryFn: () => get<TeachingData>(`/academic/teachers/${id}/assignments`),
  })
  const classes = useQuery({
    queryKey: ['academic', 'classes'],
    queryFn: () => get<{ data: ClassRow[] }>('/academic/classes'),
    enabled: canManage,
  })
  const [classId, setClassId] = useState('')
  const [sectionId, setSectionId] = useState('')
  const [subjectId, setSubjectId] = useState(ALL)
  const [busy, setBusy] = useState(false)

  if (teaching.isError)
    return <p className='text-muted-foreground'>{t('teaching.noAccess')}</p>
  if (!teaching.data)
    return <p className='text-muted-foreground'>{t('app.loading')}</p>

  const data = teaching.data
  const chosenClass = classes.data?.data.find((c) => c.id === classId)

  async function save(picks: Pick[]): Promise<boolean> {
    setBusy(true)
    try {
      const fresh = await put<TeachingData>(
        `/academic/teachers/${id}/assignments`,
        {
          assignments: picks,
        }
      )
      client.setQueryData(key, fresh)
      // Who sees which students has changed.
      await client.invalidateQueries({ queryKey: ['students'] })
      toast.success(t('teaching.saved'))
      return true
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
      return false
    } finally {
      setBusy(false)
    }
  }

  const current: Pick[] = data.assignments.map((a) => ({
    section: a.section.id,
    subject: a.subject?.id ?? null,
  }))

  return (
    <div className='grid gap-4 md:grid-cols-2'>
      <Card>
        <CardHeader>
          <CardTitle>{t('teaching.classTeacherOf')}</CardTitle>
        </CardHeader>
        <CardContent className='space-y-2'>
          {data.class_teacher_of.length === 0 ? (
            <p className='text-muted-foreground'>{t('teaching.noClass')}</p>
          ) : (
            <div className='flex flex-wrap gap-1'>
              {data.class_teacher_of.map((s) => (
                <Badge key={s.id}>{s.name}</Badge>
              ))}
            </div>
          )}
          <p className='text-xs text-muted-foreground'>
            {t('teaching.classTeacherHelp')}
          </p>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{t('teaching.teaches')}</CardTitle>
        </CardHeader>
        <CardContent className='space-y-3'>
          {data.assignments.length === 0 ? (
            <p className='text-muted-foreground'>{t('teaching.none')}</p>
          ) : (
            <ul className='divide-y rounded-md border'>
              {data.assignments.map((a, i) => (
                <li
                  key={`${a.section.id}-${a.subject?.id ?? 'all'}`}
                  className='flex items-center justify-between gap-2 p-2'
                >
                  <span>
                    {a.section.name}
                    <span className='text-muted-foreground'>
                      {' '}
                      · {a.subject?.name ?? t('teaching.allSubjects')}
                    </span>
                  </span>
                  {canManage && (
                    <Button
                      variant='ghost'
                      size='icon'
                      disabled={busy}
                      aria-label={t('teaching.remove', {
                        name: a.section.name,
                      })}
                      onClick={() =>
                        void save(current.filter((_, j) => j !== i))
                      }
                    >
                      <Trash2 />
                    </Button>
                  )}
                </li>
              ))}
            </ul>
          )}

          {canManage && (
            <div className='grid gap-3 rounded-md border p-3'>
              <p className='text-sm font-medium'>{t('teaching.add')}</p>
              <div className='grid gap-2 sm:grid-cols-3'>
                <div className='grid gap-1'>
                  <Label htmlFor='teach-class'>{t('teaching.class')}</Label>
                  <Select
                    value={classId}
                    onValueChange={(v) => {
                      setClassId(v)
                      setSectionId('')
                      setSubjectId(ALL)
                    }}
                  >
                    <SelectTrigger id='teach-class' className='w-full'>
                      <SelectValue placeholder={t('ui.choose')} />
                    </SelectTrigger>
                    <SelectContent>
                      {classes.data?.data.map((c) => (
                        <SelectItem key={c.id} value={c.id}>
                          {c.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
                <div className='grid gap-1'>
                  <Label htmlFor='teach-section'>{t('teaching.section')}</Label>
                  <Select
                    value={sectionId}
                    onValueChange={setSectionId}
                    disabled={!chosenClass}
                  >
                    <SelectTrigger id='teach-section' className='w-full'>
                      <SelectValue placeholder={t('ui.choose')} />
                    </SelectTrigger>
                    <SelectContent>
                      {chosenClass?.sections.map((s) => (
                        <SelectItem key={s.id} value={s.id}>
                          {s.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
                <div className='grid gap-1'>
                  <Label htmlFor='teach-subject'>{t('teaching.subject')}</Label>
                  <Select
                    value={subjectId}
                    onValueChange={setSubjectId}
                    disabled={!chosenClass}
                  >
                    <SelectTrigger id='teach-subject' className='w-full'>
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value={ALL}>
                        {t('teaching.allSubjects')}
                      </SelectItem>
                      {chosenClass?.subjects.map((s) => (
                        <SelectItem key={s.subject} value={s.subject}>
                          {s.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
              </div>
              <Button
                className='justify-self-start'
                disabled={busy || sectionId === ''}
                onClick={() =>
                  void save([
                    ...current,
                    {
                      section: sectionId,
                      subject: subjectId === ALL ? null : subjectId,
                    },
                  ]).then((ok) => {
                    if (!ok) return
                    setSectionId('')
                    setSubjectId(ALL)
                  })
                }
              >
                <Plus /> {t('teaching.addButton')}
              </Button>
            </div>
          )}
          <p className='text-xs text-muted-foreground'>{t('teaching.help')}</p>
        </CardContent>
      </Card>
    </div>
  )
}
