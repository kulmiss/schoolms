import { useState } from 'react'
import { z } from 'zod'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { type ColumnDef } from '@tanstack/react-table'
import { Plus } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, get, post } from '@/lib/api'
import { showServerErrors } from '@/lib/forms'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Form } from '@/components/ui/form'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { DataTable, DataTableColumnHeader } from '@/components/data-table'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { TextField } from '@/features/auth/text-field'

interface Branch {
  id: string
  name: string
  code: string
  is_main: boolean
}

export function Branches() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [adding, setAdding] = useState(false)
  const [archiving, setArchiving] = useState<Branch | null>(null)
  const branches = useQuery({
    queryKey: ['branches'],
    queryFn: () => get<{ data: Branch[] }>('/branches'),
  })

  async function archive() {
    if (!archiving) return
    try {
      await del(`/branches/${archiving.id}`)
      toast.success(t('recycle.moved', { days: 30 }))
      await client.invalidateQueries({ queryKey: ['branches'] })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setArchiving(null)
    }
  }

  const columns: ColumnDef<Branch>[] = [
    {
      accessorKey: 'name',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('branches.name')} />
      ),
      cell: ({ row }) => (
        <span className='font-medium'>
          {row.original.name}
          {row.original.is_main && (
            <Badge className='ms-2' variant='secondary'>
              {t('branches.main')}
            </Badge>
          )}
        </span>
      ),
      enableHiding: false,
    },
    {
      accessorKey: 'code',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('branches.code')} />
      ),
    },
    {
      id: 'actions',
      header: () => <span className='sr-only'>{t('ui.table.actions')}</span>,
      cell: ({ row }) =>
        !row.original.is_main && (
          <Button
            variant='ghost'
            size='sm'
            onClick={() => setArchiving(row.original)}
          >
            {t('branches.archive')}
          </Button>
        ),
      enableSorting: false,
      enableHiding: false,
    },
  ]

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('branches.title')}
          description={t('branches.description')}
          actions={
            <Button onClick={() => setAdding(true)}>
              <Plus /> {t('branches.add')}
            </Button>
          }
        />
        <DataTable
          columns={columns}
          data={branches.data?.data ?? []}
          loading={branches.isLoading}
          searchKey='name'
          emptyText={t('branches.empty')}
        />
      </Main>
      <AddBranchDialog open={adding} onOpenChange={setAdding} />
      <ConfirmDialog
        open={archiving !== null}
        onOpenChange={(open) => !open && setArchiving(null)}
        title={t('branches.archive')}
        desc={archiving?.name ?? ''}
        confirmText={t('branches.archive')}
        destructive
        handleConfirm={() => void archive()}
      />
    </>
  )
}

const schema = z.object({
  name: z.string().trim().min(1).max(120),
  code: z
    .string()
    .trim()
    .min(1)
    .max(16)
    .regex(/^[A-Za-z0-9-]+$/),
})

function AddBranchDialog({
  open,
  onOpenChange,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { name: '', code: '' },
  })

  async function onSubmit(values: z.infer<typeof schema>) {
    try {
      await post('/branches', { ...values, code: values.code.toUpperCase() })
      toast.success(t('app.saved'))
      form.reset()
      onOpenChange(false)
      await client.invalidateQueries({ queryKey: ['branches'] })
    } catch (e) {
      showServerErrors(form, e)
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className='sm:max-w-md'>
        <DialogHeader className='text-start'>
          <DialogTitle>{t('branches.add')}</DialogTitle>
          <DialogDescription>{t('branches.description')}</DialogDescription>
        </DialogHeader>
        <Form {...form}>
          <form
            onSubmit={form.handleSubmit(onSubmit)}
            className='grid gap-3'
            noValidate
          >
            {form.formState.errors.root && (
              <p role='alert' className='text-sm text-destructive'>
                {form.formState.errors.root.message}
              </p>
            )}
            <TextField
              control={form.control}
              name='name'
              label={t('branches.name')}
            />
            <TextField
              control={form.control}
              name='code'
              label={t('branches.code')}
              autoCapitalize='characters'
            />
            <Button disabled={form.formState.isSubmitting}>
              {t('branches.add')}
            </Button>
          </form>
        </Form>
      </DialogContent>
    </Dialog>
  )
}
