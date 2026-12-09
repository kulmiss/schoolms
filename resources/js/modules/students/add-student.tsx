import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { useNavigate } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, post } from '@/lib/api'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { EntityDialog, type FieldValue } from '@/components/entity-dialog'
import { duplicateMatches } from './api'
import { cleanValues, useStudentFields } from './fields'

export function AddStudentDialog({
  open,
  onOpenChange,
  today,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  today: string
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const navigate = useNavigate()
  const fields = useStudentFields(true)
  const [pending, setPending] = useState<{
    values: Record<string, FieldValue | null>
    matches: { id: string; name: string; student_no?: string }[]
  } | null>(null)

  async function create(
    values: Record<string, FieldValue | null>,
    allowDuplicate = false
  ) {
    const created = await post<{ id: string }>('/students', {
      ...cleanValues(values, fields),
      ...(allowDuplicate ? { allow_duplicate: true } : {}),
    })
    await client.invalidateQueries({ queryKey: ['students'] })
    await navigate({ to: '/students/$id', params: { id: created.id } })
  }

  return (
    <>
      <EntityDialog
        open={open}
        onOpenChange={onOpenChange}
        title={t('students.add')}
        fields={fields}
        initial={{ admitted_on: today }}
        submitText={t('students.add')}
        onSubmit={async (values) => {
          try {
            await create(values)
          } catch (e) {
            if (e instanceof ApiError && e.code === 'possible_duplicate') {
              setPending({ values, matches: duplicateMatches(e.body) })
              return
            }
            throw e
          }
        }}
      />
      <ConfirmDialog
        open={pending !== null}
        onOpenChange={(o) => !o && setPending(null)}
        title={t('students.duplicateTitle')}
        desc={
          <div className='space-y-2'>
            <p>{t('students.duplicateText')}</p>
            <ul className='list-disc ps-5'>
              {pending?.matches.map((m) => (
                <li key={m.id}>
                  {m.name} {m.student_no && `(${m.student_no})`}
                </li>
              ))}
            </ul>
          </div>
        }
        confirmText={t('students.addAnyway')}
        handleConfirm={() => {
          const p = pending
          setPending(null)
          if (p)
            create(p.values, true).catch((e: unknown) =>
              toast.error(e instanceof ApiError ? e.message : t('app.error'))
            )
        }}
      />
    </>
  )
}
