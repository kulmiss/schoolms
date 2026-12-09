import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Pencil, Plus, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, get, post, put } from '@/lib/api'
import { useCan } from '@/lib/session'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { EntityDialog } from '@/components/entity-dialog'
import {
  type ClassRow,
  type SectionRow,
  useAcademicAction,
  useAcademicSave,
  useClasses,
  useSubjects,
} from './api'

const LEVELS = [
  'kg',
  'primary',
  'secondary',
  'tuition',
  'language',
  'computer',
  'skills',
]

type Editing =
  | { kind: 'class'; row?: ClassRow }
  | { kind: 'section'; row: ClassRow; section?: SectionRow }
  | null

interface Member {
  id: string
  name: string
}

export function Classes() {
  const { t } = useTranslation()
  const can = useCan()
  const canManage = can('academic.manage')
  const classes = useClasses()
  const run = useAcademicAction()
  const save = useAcademicSave()
  const [editing, setEditing] = useState<Editing>(null)
  const [subjectsOf, setSubjectsOf] = useState<ClassRow | null>(null)
  const [deleting, setDeleting] = useState<
    | { kind: 'class'; row: ClassRow }
    | { kind: 'section'; row: ClassRow; section: SectionRow }
    | null
  >(null)

  // Branches and staff for the section form (only people who may see them).
  const branches = useQuery({
    queryKey: ['branches'],
    queryFn: () => get<{ data: { id: string; name: string }[] }>('/branches'),
    enabled: canManage && can('branches.manage'),
  })
  const staff = useQuery({
    queryKey: ['members', 'staff'],
    queryFn: () => get<{ data: Member[] }>('/members?staff=1&per_page=200'),
    enabled: canManage && can('members.view'),
  })

  const sectionFields = [
    { name: 'name', label: t('academic.sectionName') },
    ...(branches.data
      ? [
          {
            name: 'branch',
            label: t('academic.branch'),
            type: 'select' as const,
            optional: true,
            noneLabel: t('academic.mainBranch'),
            options: branches.data.data.map((b) => ({
              value: b.id,
              label: b.name,
            })),
          },
        ]
      : []),
    {
      name: 'capacity',
      label: t('academic.capacity'),
      type: 'number' as const,
    },
    ...(staff.data
      ? [
          {
            name: 'class_teacher',
            label: t('academic.classTeacher'),
            type: 'select' as const,
            optional: true,
            options: staff.data.data.map((m) => ({
              value: m.id,
              label: m.name,
            })),
          },
        ]
      : []),
  ]

  return (
    <div className='space-y-4'>
      {canManage && (
        <Button onClick={() => setEditing({ kind: 'class' })}>
          <Plus /> {t('academic.addClass')}
        </Button>
      )}
      {classes.data?.data.length === 0 && (
        <p className='text-sm text-muted-foreground'>
          {t('academic.noClasses')}
        </p>
      )}
      <div className='grid gap-4 md:grid-cols-2'>
        {classes.data?.data.map((row) => (
          <Card key={row.id}>
            <CardHeader className='flex flex-row items-start justify-between gap-2'>
              <div>
                <CardTitle>{row.name}</CardTitle>
                <p className='text-sm text-muted-foreground'>
                  {t(`levels.${row.level}`)}
                </p>
              </div>
              {canManage && (
                <div className='flex gap-1'>
                  <Button
                    size='sm'
                    variant='ghost'
                    aria-label={t('academic.edit')}
                    onClick={() => setEditing({ kind: 'class', row })}
                  >
                    <Pencil />
                  </Button>
                  <Button
                    size='sm'
                    variant='ghost'
                    aria-label={t('academic.delete')}
                    onClick={() => setDeleting({ kind: 'class', row })}
                  >
                    <Trash2 />
                  </Button>
                </div>
              )}
            </CardHeader>
            <CardContent className='space-y-3 text-sm'>
              <div>
                <p className='mb-1 font-medium'>{t('academic.sections')}</p>
                <ul className='flex flex-wrap gap-2'>
                  {row.sections.map((s) => (
                    <li
                      key={s.id}
                      className='flex items-center gap-1 rounded-md border px-2 py-0.5'
                    >
                      <span>
                        <span className='font-medium'>{s.name}</span>
                        {s.branch && ` · ${s.branch.name}`}
                        {s.class_teacher && (
                          <span className='text-muted-foreground'>
                            {' '}
                            · {s.class_teacher.name}
                          </span>
                        )}
                      </span>
                      {canManage && (
                        <>
                          <Button
                            size='icon'
                            variant='ghost'
                            className='size-6'
                            aria-label={t('academic.editNamed', {
                              name: `${row.name} ${s.name}`,
                            })}
                            onClick={() =>
                              setEditing({ kind: 'section', row, section: s })
                            }
                          >
                            <Pencil className='size-3' />
                          </Button>
                          <Button
                            size='icon'
                            variant='ghost'
                            className='size-6'
                            aria-label={t('academic.deleteNamedShort', {
                              name: `${row.name} ${s.name}`,
                            })}
                            onClick={() =>
                              setDeleting({ kind: 'section', row, section: s })
                            }
                          >
                            <Trash2 className='size-3' />
                          </Button>
                        </>
                      )}
                    </li>
                  ))}
                  {canManage && (
                    <li>
                      <Button
                        size='sm'
                        variant='ghost'
                        className='h-6 px-2'
                        onClick={() => setEditing({ kind: 'section', row })}
                      >
                        <Plus /> {t('academic.addSection')}
                      </Button>
                    </li>
                  )}
                </ul>
              </div>
              <div>
                <p className='mb-1 font-medium'>{t('academic.subjects')}</p>
                <p className='text-muted-foreground'>
                  {row.subjects.length === 0
                    ? t('academic.noClassSubjects')
                    : row.subjects
                        .map((s) => (s.is_elective ? `${s.name}*` : s.name))
                        .join(', ')}
                </p>
                {canManage && (
                  <Button
                    size='sm'
                    variant='outline'
                    className='mt-2'
                    onClick={() => setSubjectsOf(row)}
                  >
                    {t('academic.chooseSubjects')}
                  </Button>
                )}
              </div>
            </CardContent>
          </Card>
        ))}
      </div>

      <EntityDialog
        open={editing?.kind === 'class'}
        onOpenChange={(o) => !o && setEditing(null)}
        title={
          editing?.kind === 'class' && editing.row
            ? t('academic.editClass')
            : t('academic.addClass')
        }
        description={
          editing?.kind === 'class' && !editing.row
            ? t('academic.classHint')
            : undefined
        }
        fields={[
          { name: 'name', label: t('academic.name') },
          {
            name: 'level',
            label: t('academic.level'),
            type: 'select',
            options: LEVELS.map((l) => ({ value: l, label: t(`levels.${l}`) })),
          },
          {
            name: 'sort',
            label: t('academic.sort'),
            type: 'number',
            hint: t('academic.sortHint'),
          },
        ]}
        initial={{
          name: editing?.kind === 'class' ? (editing.row?.name ?? '') : '',
          level: editing?.kind === 'class' ? (editing.row?.level ?? '') : '',
          sort:
            editing?.kind === 'class' && editing.row
              ? String(editing.row.sort)
              : '',
        }}
        onSubmit={(values) =>
          save(() =>
            editing?.kind === 'class' && editing.row
              ? put(`/academic/classes/${editing.row.id}`, values)
              : post('/academic/classes', values)
          )
        }
      />
      <EntityDialog
        open={editing?.kind === 'section'}
        onOpenChange={(o) => !o && setEditing(null)}
        title={
          editing?.kind === 'section'
            ? `${editing.row.name} · ${editing.section ? t('academic.editSection') : t('academic.addSection')}`
            : ''
        }
        fields={sectionFields}
        initial={{
          name:
            editing?.kind === 'section' ? (editing.section?.name ?? '') : '',
          branch:
            editing?.kind === 'section'
              ? (editing.section?.branch?.id ?? '')
              : '',
          capacity:
            editing?.kind === 'section' && editing.section?.capacity
              ? String(editing.section.capacity)
              : '',
          class_teacher:
            editing?.kind === 'section'
              ? (editing.section?.class_teacher?.id ?? '')
              : '',
        }}
        onSubmit={(values) =>
          save(() =>
            editing?.kind === 'section' && editing.section
              ? put(`/academic/sections/${editing.section.id}`, values)
              : post(
                  `/academic/classes/${editing?.kind === 'section' ? editing.row.id : ''}/sections`,
                  values
                )
          )
        }
      />
      {subjectsOf && (
        <ClassSubjectsDialog
          row={subjectsOf}
          onClose={() => setSubjectsOf(null)}
        />
      )}
      <ConfirmDialog
        open={deleting !== null}
        onOpenChange={(o) => !o && setDeleting(null)}
        title={t('academic.delete')}
        desc={t('academic.deleteNamed', {
          name: deleting
            ? deleting.kind === 'class'
              ? deleting.row.name
              : `${deleting.row.name} ${deleting.section.name}`
            : '',
        })}
        confirmText={t('academic.delete')}
        destructive
        handleConfirm={() => {
          const target = deleting
          setDeleting(null)
          if (target)
            void run(
              () =>
                target.kind === 'class'
                  ? del(`/academic/classes/${target.row.id}`)
                  : del(`/academic/sections/${target.section.id}`),
              t('recycle.moved', { days: 30 })
            )
        }}
      />
    </div>
  )
}

function ClassSubjectsDialog({
  row,
  onClose,
}: {
  row: ClassRow
  onClose: () => void
}) {
  const { t } = useTranslation()
  const subjects = useSubjects()
  const save = useAcademicSave()
  const [chosen, setChosen] = useState<
    Record<string, { elective: boolean; periods: string }>
  >(() =>
    Object.fromEntries(
      row.subjects.map((s) => [
        s.subject,
        {
          elective: s.is_elective,
          periods:
            s.periods_per_week === null ? '' : String(s.periods_per_week),
        },
      ])
    )
  )
  const [busy, setBusy] = useState(false)

  async function submit() {
    setBusy(true)
    try {
      await save(() =>
        put(`/academic/classes/${row.id}/subjects`, {
          subjects: Object.entries(chosen).map(([subject, c]) => ({
            subject,
            is_elective: c.elective,
            periods_per_week: c.periods === '' ? null : Number(c.periods),
          })),
        })
      )
      toast.success(t('app.saved'))
      onClose()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90svh] overflow-y-auto'>
        <DialogHeader>
          <DialogTitle>
            {t('academic.subjectsOf', { name: row.name })}
          </DialogTitle>
        </DialogHeader>
        {subjects.data?.data.length === 0 && (
          <p className='text-sm text-muted-foreground'>
            {t('academic.noSubjects')}
          </p>
        )}
        <ul className='divide-y'>
          {subjects.data?.data.map((s) => {
            const c = chosen[s.id]
            return (
              <li
                key={s.id}
                className='flex flex-wrap items-center gap-3 py-2 text-sm'
              >
                <Checkbox
                  id={`cs-${s.id}`}
                  checked={!!c}
                  onCheckedChange={(on) =>
                    setChosen((prev) => {
                      const next = { ...prev }
                      if (on === true)
                        next[s.id] = { elective: false, periods: '' }
                      else delete next[s.id]
                      return next
                    })
                  }
                />
                <label htmlFor={`cs-${s.id}`} className='flex-1 font-medium'>
                  {s.name}{' '}
                  <span className='text-muted-foreground'>({s.code})</span>
                </label>
                {c && (
                  <>
                    <label className='flex items-center gap-1'>
                      <Checkbox
                        checked={c.elective}
                        onCheckedChange={(on) =>
                          setChosen((p) => ({
                            ...p,
                            [s.id]: { ...c, elective: on === true },
                          }))
                        }
                      />
                      {t('academic.elective')}
                    </label>
                    <Input
                      className='w-20'
                      inputMode='numeric'
                      aria-label={t('academic.periodsPerWeek', {
                        name: s.name,
                      })}
                      placeholder={t('academic.perWeek')}
                      value={c.periods}
                      onChange={(e) =>
                        setChosen((p) => ({
                          ...p,
                          [s.id]: {
                            ...c,
                            periods: e.target.value
                              .replace(/\D/g, '')
                              .slice(0, 2),
                          },
                        }))
                      }
                    />
                  </>
                )}
              </li>
            )
          })}
        </ul>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button onClick={() => void submit()} disabled={busy}>
            {t('app.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
