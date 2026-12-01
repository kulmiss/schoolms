import { useState } from 'react'
import { type ColumnDef } from '@tanstack/react-table'
import { Plus } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { del, post, put } from '@/lib/api'
import { useCan } from '@/lib/session'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { DataTable, DataTableColumnHeader } from '@/components/data-table'
import { EntityDialog } from '@/components/entity-dialog'
import {
  type Subject,
  useAcademicAction,
  useAcademicSave,
  useSubjects,
} from './api'

export function Subjects() {
  const { t } = useTranslation()
  const canManage = useCan()('academic.manage')
  const subjects = useSubjects()
  const run = useAcademicAction()
  const save = useAcademicSave()
  const [editing, setEditing] = useState<Subject | 'new' | null>(null)
  const [deleting, setDeleting] = useState<Subject | null>(null)

  const columns: ColumnDef<Subject>[] = [
    {
      accessorKey: 'name',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('academic.name')} />
      ),
      cell: ({ row }) => (
        <span className='font-medium'>{row.original.name}</span>
      ),
      enableHiding: false,
    },
    {
      accessorKey: 'code',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('academic.code')} />
      ),
    },
    ...(canManage
      ? [
          {
            id: 'actions',
            header: () => (
              <span className='sr-only'>{t('ui.table.actions')}</span>
            ),
            cell: ({ row }) => (
              <div className='flex justify-end gap-2'>
                <Button
                  size='sm'
                  variant='outline'
                  onClick={() => setEditing(row.original)}
                >
                  {t('academic.edit')}
                </Button>
                <Button
                  size='sm'
                  variant='ghost'
                  onClick={() => setDeleting(row.original)}
                >
                  {t('academic.delete')}
                </Button>
              </div>
            ),
            enableSorting: false,
            enableHiding: false,
          } satisfies ColumnDef<Subject>,
        ]
      : []),
  ]

  return (
    <div className='space-y-4'>
      {canManage && (
        <Button onClick={() => setEditing('new')}>
          <Plus /> {t('academic.addSubject')}
        </Button>
      )}
      <DataTable
        columns={columns}
        data={subjects.data?.data ?? []}
        loading={subjects.isLoading}
        searchKey='name'
        emptyText={t('academic.noSubjects')}
      />
      <EntityDialog
        open={editing !== null}
        onOpenChange={(o) => !o && setEditing(null)}
        title={
          editing === 'new'
            ? t('academic.addSubject')
            : t('academic.editSubject')
        }
        fields={[
          { name: 'name', label: t('academic.name') },
          {
            name: 'code',
            label: t('academic.code'),
            hint: t('academic.codeHint'),
          },
        ]}
        initial={{
          name: editing && editing !== 'new' ? editing.name : '',
          code: editing && editing !== 'new' ? editing.code : '',
        }}
        onSubmit={(values) =>
          save(() =>
            editing && editing !== 'new'
              ? put(`/academic/subjects/${editing.id}`, values)
              : post('/academic/subjects', values)
          )
        }
      />
      <ConfirmDialog
        open={deleting !== null}
        onOpenChange={(o) => !o && setDeleting(null)}
        title={t('academic.delete')}
        desc={t('academic.deleteNamed', { name: deleting?.name ?? '' })}
        confirmText={t('academic.delete')}
        destructive
        handleConfirm={() => {
          const target = deleting
          setDeleting(null)
          if (target)
            void run(
              () => del(`/academic/subjects/${target.id}`),
              t('recycle.moved', { days: 30 })
            )
        }}
      />
    </div>
  )
}
