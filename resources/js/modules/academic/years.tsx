import { useState } from 'react'
import { Pencil, Plus, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { del, post, put } from '@/lib/api'
import { useCan } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { EntityDialog, type FieldValue } from '@/components/entity-dialog'
import {
  type Term,
  type Year,
  useAcademicAction,
  useAcademicSave,
  useYears,
} from './api'

type Editing =
  | { kind: 'year'; year?: Year }
  | { kind: 'term'; year: Year; term?: Term }
  | null

export function Years() {
  const { t } = useTranslation()
  const { day } = useDates()
  const canManage = useCan()('academic.manage')
  const years = useYears()
  const run = useAcademicAction()
  const save = useAcademicSave()
  const [editing, setEditing] = useState<Editing>(null)
  const [deleting, setDeleting] = useState<
    { kind: 'year'; year: Year } | { kind: 'term'; term: Term } | null
  >(null)

  const range = (x: { starts_on: string; ends_on: string }) =>
    `${day(x.starts_on)} – ${day(x.ends_on)}`

  const fields = [
    { name: 'name', label: t('academic.name') },
    { name: 'starts_on', label: t('academic.startsOn'), type: 'date' as const },
    { name: 'ends_on', label: t('academic.endsOn'), type: 'date' as const },
  ]

  return (
    <div className='space-y-4'>
      {canManage && (
        <Button onClick={() => setEditing({ kind: 'year' })}>
          <Plus /> {t('academic.addYear')}
        </Button>
      )}
      {years.data?.data.length === 0 && (
        <p className='text-sm text-muted-foreground'>{t('academic.noYears')}</p>
      )}
      {years.data?.data.map((year) => (
        <Card key={year.id}>
          <CardHeader className='flex flex-row flex-wrap items-center justify-between gap-2'>
            <div>
              <CardTitle className='flex flex-wrap items-center gap-2'>
                {year.name}
                {year.is_current && <Badge>{t('academic.current')}</Badge>}
                {year.archived && (
                  <Badge variant='outline'>{t('academic.archived')}</Badge>
                )}
              </CardTitle>
              <p className='text-sm text-muted-foreground'>{range(year)}</p>
            </div>
            {canManage && (
              <div className='flex flex-wrap gap-2'>
                {!year.is_current && !year.archived && (
                  <Button
                    size='sm'
                    variant='outline'
                    onClick={() =>
                      void run(() => post(`/academic/years/${year.id}/current`))
                    }
                  >
                    {t('academic.makeCurrent')}
                  </Button>
                )}
                {!year.is_current && (
                  <Button
                    size='sm'
                    variant='outline'
                    onClick={() =>
                      void run(() =>
                        post(
                          `/academic/years/${year.id}/${year.archived ? 'unarchive' : 'archive'}`
                        )
                      )
                    }
                  >
                    {year.archived
                      ? t('academic.unarchive')
                      : t('academic.archive')}
                  </Button>
                )}
                {!year.archived && (
                  <>
                    <Button
                      size='sm'
                      variant='ghost'
                      aria-label={t('academic.edit')}
                      onClick={() => setEditing({ kind: 'year', year })}
                    >
                      <Pencil />
                    </Button>
                    {!year.is_current && (
                      <Button
                        size='sm'
                        variant='ghost'
                        aria-label={t('academic.delete')}
                        onClick={() => setDeleting({ kind: 'year', year })}
                      >
                        <Trash2 />
                      </Button>
                    )}
                  </>
                )}
              </div>
            )}
          </CardHeader>
          <CardContent className='space-y-2'>
            <p className='text-sm font-medium'>{t('academic.terms')}</p>
            {year.terms.length === 0 && (
              <p className='text-sm text-muted-foreground'>
                {t('academic.noTerms')}
              </p>
            )}
            <ul className='divide-y rounded-md border'>
              {year.terms.map((term) => (
                <li
                  key={term.id}
                  className='flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm'
                >
                  <span>
                    <span className='font-medium'>{term.name}</span>{' '}
                    <span className='text-muted-foreground'>{range(term)}</span>
                  </span>
                  {canManage && !year.archived && (
                    <span className='flex gap-1'>
                      <Button
                        size='sm'
                        variant='ghost'
                        aria-label={t('academic.edit')}
                        onClick={() => setEditing({ kind: 'term', year, term })}
                      >
                        <Pencil />
                      </Button>
                      <Button
                        size='sm'
                        variant='ghost'
                        aria-label={t('academic.delete')}
                        onClick={() => setDeleting({ kind: 'term', term })}
                      >
                        <Trash2 />
                      </Button>
                    </span>
                  )}
                </li>
              ))}
            </ul>
            {canManage && !year.archived && (
              <Button
                size='sm'
                variant='outline'
                onClick={() => setEditing({ kind: 'term', year })}
              >
                <Plus /> {t('academic.addTerm')}
              </Button>
            )}
          </CardContent>
        </Card>
      ))}

      <EntityDialog
        open={editing !== null}
        onOpenChange={(o) => !o && setEditing(null)}
        title={
          editing?.kind === 'term'
            ? editing.term
              ? t('academic.editTerm')
              : t('academic.addTerm')
            : editing?.year
              ? t('academic.editYear')
              : t('academic.addYear')
        }
        description={
          editing?.kind === 'year' ? t('academic.yearHint') : undefined
        }
        fields={fields}
        initial={valuesOf(editing)}
        onSubmit={(values) =>
          save(() => {
            if (editing?.kind === 'term') {
              return editing.term
                ? put(`/academic/terms/${editing.term.id}`, values)
                : post(`/academic/years/${editing.year.id}/terms`, values)
            }
            return editing?.year
              ? put(`/academic/years/${editing.year.id}`, values)
              : post('/academic/years', values)
          })
        }
      />
      <ConfirmDialog
        open={deleting !== null}
        onOpenChange={(o) => !o && setDeleting(null)}
        title={t('academic.delete')}
        desc={
          deleting?.kind === 'year'
            ? t('academic.deleteYear', { name: deleting.year.name })
            : t('academic.deleteTerm', { name: deleting?.term.name ?? '' })
        }
        confirmText={t('academic.delete')}
        destructive
        handleConfirm={() => {
          const target = deleting
          setDeleting(null)
          if (target)
            void run(() =>
              target.kind === 'year'
                ? del(`/academic/years/${target.year.id}`)
                : del(`/academic/terms/${target.term.id}`)
            )
        }}
      />
    </div>
  )
}

function valuesOf(editing: Editing): Record<string, FieldValue> {
  const source = editing?.kind === 'term' ? editing.term : editing?.year
  return {
    name: source?.name ?? '',
    starts_on: source?.starts_on ?? '',
    ends_on: source?.ends_on ?? '',
  }
}
