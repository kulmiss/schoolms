import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Pencil, Phone, Plus, Unlink } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, get, post, put } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { ConfirmDialog } from '@/components/confirm-dialog'
import {
  EntityDialog,
  type EntityField,
  type FieldValue,
} from '@/components/entity-dialog'
import {
  type GuardianLink,
  RELATIONS,
  type Student,
  duplicateMatches,
} from './api'
import { cleanValues } from './fields'

interface Found {
  id: string
  name: string
  phone: string | null
  students: number
}

type Mode =
  | { kind: 'new' }
  | { kind: 'existing'; guardian: Found }
  | { kind: 'link'; link: GuardianLink }
  | { kind: 'details'; link: GuardianLink }
  | { kind: 'unlink'; link: GuardianLink }
  | null

export function Guardians({
  student,
  canManage,
  onChanged,
}: {
  student: Student
  canManage: boolean
  onChanged: () => Promise<unknown>
}) {
  const { t } = useTranslation()
  const [mode, setMode] = useState<Mode>(null)
  const [duplicate, setDuplicate] = useState<{
    values: Record<string, FieldValue | null>
    match: { id: string; name: string }
  } | null>(null)

  const relationField: EntityField = {
    name: 'relation',
    label: t('guardians.relation'),
    type: 'select',
    options: RELATIONS.map((r) => ({
      value: r,
      label: t(`guardians.relations.${r}`),
    })),
  }
  const flagFields: EntityField[] = [
    { name: 'is_primary', label: t('guardians.primary'), type: 'checkbox' },
    { name: 'is_emergency', label: t('guardians.emergency'), type: 'checkbox' },
    { name: 'can_pick_up', label: t('guardians.pickUp'), type: 'checkbox' },
  ]
  const detailFields: EntityField[] = [
    { name: 'first_name', label: t('students.firstName') },
    { name: 'last_name', label: t('students.lastName') },
    { name: 'occupation', label: t('guardians.occupation') },
    ...(student.can.edit_contact
      ? [
          { name: 'phone', label: t('students.phone') },
          { name: 'email', label: t('students.email') },
          {
            name: 'address',
            label: t('students.address'),
            type: 'textarea' as const,
          },
        ]
      : []),
    ...(student.can.edit_identity
      ? [{ name: 'national_id', label: t('students.nationalId') }]
      : []),
  ]
  const linkDefaults = {
    relation: 'guardian',
    is_primary: student.guardians.length === 0,
    is_emergency: student.guardians.length === 0,
    can_pick_up: true,
  }

  const failed = (e: unknown) =>
    toast.error(e instanceof ApiError ? e.message : t('app.error'))

  async function addNew(
    values: Record<string, FieldValue | null>,
    allowDuplicate = false
  ) {
    await post(`/students/${student.id}/guardians`, {
      ...cleanValues(values, [relationField, ...flagFields, ...detailFields]),
      ...(allowDuplicate ? { allow_duplicate: true } : {}),
    })
    await onChanged()
  }

  async function linkExisting(
    guardianId: string,
    values: Record<string, FieldValue | null>
  ) {
    await post(`/students/${student.id}/guardians`, {
      ...cleanValues(values, [relationField, ...flagFields]),
      guardian: guardianId,
    })
    await onChanged()
  }

  return (
    <div className='flex flex-col gap-4'>
      {canManage && (
        <GuardianSearch
          onNew={() => setMode({ kind: 'new' })}
          onPick={(g) => setMode({ kind: 'existing', guardian: g })}
        />
      )}

      {student.guardians.length === 0 ? (
        <p className='text-muted-foreground'>{t('guardians.none')}</p>
      ) : (
        <div className='grid gap-4 md:grid-cols-2'>
          {student.guardians.map((g) => (
            <Card key={g.link}>
              <CardHeader className='flex flex-row items-start justify-between gap-2'>
                <div>
                  <CardTitle>{g.name}</CardTitle>
                  <p className='text-sm text-muted-foreground'>
                    {t(`guardians.relations.${g.relation}`)}
                    {g.occupation && ` · ${g.occupation}`}
                  </p>
                </div>
                {canManage && (
                  <div className='flex'>
                    <Button
                      variant='ghost'
                      size='icon'
                      aria-label={t('guardians.editDetails', { name: g.name })}
                      onClick={() => setMode({ kind: 'details', link: g })}
                    >
                      <Pencil />
                    </Button>
                    <Button
                      variant='ghost'
                      size='icon'
                      aria-label={t('guardians.unlink', { name: g.name })}
                      onClick={() => setMode({ kind: 'unlink', link: g })}
                    >
                      <Unlink />
                    </Button>
                  </div>
                )}
              </CardHeader>
              <CardContent className='space-y-2'>
                <div className='flex flex-wrap gap-1'>
                  {g.is_primary && <Badge>{t('guardians.primary')}</Badge>}
                  {g.is_emergency && (
                    <Badge variant='secondary'>
                      {t('guardians.emergency')}
                    </Badge>
                  )}
                  {g.can_pick_up && (
                    <Badge variant='outline'>{t('guardians.pickUp')}</Badge>
                  )}
                </div>
                {g.contact?.phone && (
                  <a
                    href={`tel:${g.contact.phone}`}
                    className='flex w-fit items-center gap-1 underline-offset-4 hover:underline'
                  >
                    <Phone className='size-4' /> {g.contact.phone}
                  </a>
                )}
                {g.contact?.email && (
                  <p className='break-all'>{g.contact.email}</p>
                )}
                {canManage && (
                  <Button
                    variant='outline'
                    size='sm'
                    onClick={() => setMode({ kind: 'link', link: g })}
                  >
                    {t('guardians.editLink')}
                  </Button>
                )}
              </CardContent>
            </Card>
          ))}
        </div>
      )}

      <EntityDialog
        open={mode?.kind === 'new'}
        onOpenChange={(o) => !o && setMode(null)}
        title={t('guardians.addNew')}
        fields={[...detailFields, relationField, ...flagFields]}
        initial={linkDefaults}
        submitText={t('app.add')}
        onSubmit={async (values) => {
          try {
            await addNew(values)
          } catch (e) {
            if (e instanceof ApiError && e.code === 'possible_duplicate') {
              const match = duplicateMatches(e.body)[0]
              if (match) {
                setDuplicate({ values, match })
                return
              }
            }
            throw e
          }
        }}
      />
      <EntityDialog
        open={mode?.kind === 'existing'}
        onOpenChange={(o) => !o && setMode(null)}
        title={t('guardians.linkTitle', {
          name: mode?.kind === 'existing' ? mode.guardian.name : '',
        })}
        fields={[relationField, ...flagFields]}
        initial={linkDefaults}
        submitText={t('guardians.link')}
        onSubmit={async (values) => {
          if (mode?.kind === 'existing')
            await linkExisting(mode.guardian.id, values)
        }}
      />
      <EntityDialog
        open={mode?.kind === 'link'}
        onOpenChange={(o) => !o && setMode(null)}
        title={t('guardians.editLink')}
        fields={[relationField, ...flagFields]}
        initial={
          mode?.kind === 'link'
            ? {
                relation: mode.link.relation,
                is_primary: mode.link.is_primary,
                is_emergency: mode.link.is_emergency,
                can_pick_up: mode.link.can_pick_up,
              }
            : {}
        }
        submitText={t('app.save')}
        onSubmit={async (values) => {
          if (mode?.kind !== 'link') return
          await put(`/student-guardians/${mode.link.link}`, values)
          await onChanged()
        }}
      />
      <EntityDialog
        open={mode?.kind === 'details'}
        onOpenChange={(o) => !o && setMode(null)}
        title={t('guardians.details')}
        description={t('guardians.detailsHelp')}
        fields={detailFields}
        initial={
          mode?.kind === 'details'
            ? {
                first_name: mode.link.first_name,
                last_name: mode.link.last_name,
                occupation: mode.link.occupation ?? '',
                phone: mode.link.contact?.phone ?? '',
                email: mode.link.contact?.email ?? '',
                address: mode.link.contact?.address ?? '',
                national_id: mode.link.national_id ?? '',
              }
            : {}
        }
        submitText={t('app.save')}
        onSubmit={async (values) => {
          if (mode?.kind !== 'details') return
          await put(
            `/guardians/${mode.link.id}`,
            cleanValues(values, detailFields)
          )
          await onChanged()
        }}
      />
      <ConfirmDialog
        open={mode?.kind === 'unlink'}
        onOpenChange={(o) => !o && setMode(null)}
        title={t('guardians.unlinkTitle', {
          name: mode?.kind === 'unlink' ? mode.link.name : '',
        })}
        desc={t('guardians.unlinkText')}
        destructive
        confirmText={t('guardians.unlinkButton')}
        handleConfirm={() => {
          if (mode?.kind !== 'unlink') return
          const link = mode.link.link
          setMode(null)
          del(`/student-guardians/${link}`)
            .then(() => onChanged())
            .catch(failed)
        }}
      />
      <ConfirmDialog
        open={duplicate !== null}
        onOpenChange={(o) => !o && setDuplicate(null)}
        title={t('guardians.duplicateTitle')}
        desc={t('guardians.duplicateText', {
          name: duplicate?.match.name ?? '',
        })}
        confirmText={t('guardians.linkExisting')}
        handleConfirm={() => {
          const d = duplicate
          setDuplicate(null)
          if (d) linkExisting(d.match.id, d.values).catch(failed)
        }}
      >
        <Button
          variant='link'
          className='h-auto justify-self-start p-0'
          onClick={() => {
            const d = duplicate
            setDuplicate(null)
            if (d) addNew(d.values, true).catch(failed)
          }}
        >
          {t('guardians.addAnyway')}
        </Button>
      </ConfirmDialog>
    </div>
  )
}

/** Find a guardian who is already in the school (a sibling's parent), or add a new one. */
function GuardianSearch({
  onNew,
  onPick,
}: {
  onNew: () => void
  onPick: (g: Found) => void
}) {
  const { t } = useTranslation()
  const [typed, setTyped] = useState('')
  const [search, setSearch] = useState('')

  useEffect(() => {
    const id = setTimeout(() => setSearch(typed.trim()), 300)
    return () => clearTimeout(id)
  }, [typed])

  const found = useQuery({
    queryKey: ['guardians', 'search', search],
    queryFn: () =>
      get<{ data: Found[] }>(`/guardians?search=${encodeURIComponent(search)}`),
    enabled: search.length >= 2,
  })

  return (
    <Card>
      <CardContent className='space-y-3'>
        <div className='flex flex-wrap gap-2'>
          <Input
            value={typed}
            onChange={(e) => setTyped(e.target.value)}
            placeholder={t('guardians.search')}
            aria-label={t('guardians.search')}
            className='w-full sm:w-72'
          />
          <Button onClick={onNew}>
            <Plus /> {t('guardians.addNew')}
          </Button>
        </div>
        {search.length >= 2 &&
          found.data &&
          (found.data.data.length === 0 ? (
            <p className='text-sm text-muted-foreground'>
              {t('guardians.noneFound')}
            </p>
          ) : (
            <ul className='divide-y rounded-md border'>
              {found.data.data.map((g) => (
                <li
                  key={g.id}
                  className='flex items-center justify-between gap-2 p-2'
                >
                  <div>
                    <p className='font-medium'>{g.name}</p>
                    <p className='text-xs text-muted-foreground'>
                      {g.phone && `${g.phone} · `}
                      {t('guardians.linkedTo', { count: g.students })}
                    </p>
                  </div>
                  <Button variant='outline' size='sm' onClick={() => onPick(g)}>
                    {t('guardians.link')}
                  </Button>
                </li>
              ))}
            </ul>
          ))}
      </CardContent>
    </Card>
  )
}
