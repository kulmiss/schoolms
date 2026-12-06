import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, put } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { EntityDialog } from '@/components/entity-dialog'
import { type Student } from './api'

interface FoundFamily {
  id: string
  name: string
  members: string[]
}

/** Siblings: the student's family, joining another family, a new one, or none. */
export function Family({
  student,
  canManage,
  onChanged,
}: {
  student: Student
  canManage: boolean
  onChanged: (fresh?: Student) => Promise<unknown>
}) {
  const { t } = useTranslation()
  const [creating, setCreating] = useState(false)
  const [leaving, setLeaving] = useState(false)
  const [typed, setTyped] = useState('')
  const [search, setSearch] = useState('')

  useEffect(() => {
    const id = setTimeout(() => setSearch(typed.trim()), 300)
    return () => clearTimeout(id)
  }, [typed])

  const found = useQuery({
    queryKey: ['families', 'search', search],
    queryFn: () =>
      get<{ data: FoundFamily[] }>(
        `/families?search=${encodeURIComponent(search)}`
      ),
    enabled: canManage && search.length >= 2,
  })

  const save = (body: Record<string, string | null>) =>
    put<Student>(`/students/${student.id}/family`, body)
      .then(onChanged)
      .catch((e: unknown) =>
        toast.error(e instanceof ApiError ? e.message : t('app.error'))
      )

  const family = student.family
  const others = found.data?.data.filter((f) => f.id !== family?.id) ?? []

  return (
    <div className='grid gap-4 md:grid-cols-2'>
      <Card>
        <CardHeader>
          <CardTitle>{family ? family.name : t('family.none')}</CardTitle>
        </CardHeader>
        <CardContent className='space-y-3'>
          {family && family.siblings.length === 0 && (
            <p className='text-muted-foreground'>{t('family.noSiblings')}</p>
          )}
          {family && family.siblings.length > 0 && (
            <ul className='space-y-1'>
              {family.siblings.map((s) => (
                <li key={s.id}>
                  <Link
                    to='/students/$id'
                    params={{ id: s.id }}
                    className='underline-offset-4 hover:underline'
                  >
                    {s.name}
                  </Link>{' '}
                  <span className='text-sm text-muted-foreground'>
                    {s.student_no}
                  </span>
                </li>
              ))}
            </ul>
          )}
          {!family && (
            <p className='text-muted-foreground'>{t('family.help')}</p>
          )}
          {canManage && (
            <div className='flex flex-wrap gap-2'>
              <Button variant='outline' onClick={() => setCreating(true)}>
                {t('family.new')}
              </Button>
              {family && (
                <Button variant='outline' onClick={() => setLeaving(true)}>
                  {t('family.remove')}
                </Button>
              )}
            </div>
          )}
        </CardContent>
      </Card>

      {canManage && (
        <Card>
          <CardHeader>
            <CardTitle>{t('family.join')}</CardTitle>
          </CardHeader>
          <CardContent className='space-y-3'>
            <Input
              value={typed}
              onChange={(e) => setTyped(e.target.value)}
              placeholder={t('family.search')}
              aria-label={t('family.search')}
            />
            {search.length >= 2 &&
              found.data &&
              (others.length === 0 ? (
                <p className='text-sm text-muted-foreground'>
                  {t('family.noneFound')}
                </p>
              ) : (
                <ul className='divide-y rounded-md border'>
                  {others.map((f) => (
                    <li
                      key={f.id}
                      className='flex items-center justify-between gap-2 p-2'
                    >
                      <div>
                        <p className='font-medium'>{f.name}</p>
                        <p className='text-xs text-muted-foreground'>
                          {f.members.join(', ')}
                        </p>
                      </div>
                      <Button
                        variant='outline'
                        size='sm'
                        onClick={() => {
                          setTyped('')
                          void save({ family: f.id })
                        }}
                      >
                        {t('family.joinButton')}
                      </Button>
                    </li>
                  ))}
                </ul>
              ))}
          </CardContent>
        </Card>
      )}

      <EntityDialog
        open={creating}
        onOpenChange={setCreating}
        title={t('family.new')}
        description={t('family.newHelp')}
        fields={[{ name: 'new_family', label: t('family.name') }]}
        initial={{ new_family: student.last_name }}
        submitText={t('app.save')}
        onSubmit={async (values) => {
          // An empty name would mean "no family": say so instead of removing the family.
          if (!values.new_family) {
            throw new ApiError(422, t('family.nameRequired'), {
              new_family: [t('family.nameRequired')],
            })
          }
          await onChanged(
            await put<Student>(`/students/${student.id}/family`, values)
          )
        }}
      />
      <ConfirmDialog
        open={leaving}
        onOpenChange={setLeaving}
        title={t('family.remove')}
        desc={t('family.removeText', { name: student.name })}
        confirmText={t('family.remove')}
        handleConfirm={() => {
          setLeaving(false)
          void save({ family: null })
        }}
      />
    </div>
  )
}
