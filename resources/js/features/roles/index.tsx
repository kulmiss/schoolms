import { useState } from 'react'
import { z } from 'zod'
import { useForm, useWatch } from 'react-hook-form'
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
import { Checkbox } from '@/components/ui/checkbox'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Form, FormLabel } from '@/components/ui/form'
import { Label } from '@/components/ui/label'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { DataTable, DataTableColumnHeader } from '@/components/data-table'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { TextField } from '@/features/auth/text-field'

interface Role {
  id: string
  key: string | null
  name: string
  is_system: boolean
  permissions: string[]
  members: number
}

export function Roles() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [open, setOpen] = useState(false)
  const [archiving, setArchiving] = useState<Role | null>(null)
  const roles = useQuery({
    queryKey: ['roles'],
    queryFn: () => get<{ data: Role[] }>('/roles'),
  })

  const columns: ColumnDef<Role>[] = [
    {
      accessorKey: 'name',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('roles.name')} />
      ),
      cell: ({ row }) => (
        <span className='font-medium'>
          {row.original.name}{' '}
          {row.original.is_system && (
            <Badge variant='outline' className='ms-2'>
              {t('roles.system')}
            </Badge>
          )}
        </span>
      ),
      enableHiding: false,
    },
    {
      id: 'permissions',
      accessorFn: (r) =>
        r.permissions.includes('*') ? '∞' : String(r.permissions.length),
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('roles.permissions')} />
      ),
    },
    {
      accessorKey: 'members',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('members.title')} />
      ),
      cell: ({ row }) => t('roles.members', { count: row.original.members }),
    },
    {
      id: 'actions',
      header: () => <span className='sr-only'>{t('ui.table.actions')}</span>,
      cell: ({ row }) =>
        !row.original.is_system && (
          <Button
            variant='ghost'
            size='sm'
            onClick={() => setArchiving(row.original)}
          >
            {t('roles.archive')}
          </Button>
        ),
      enableSorting: false,
      enableHiding: false,
    },
  ]

  async function archive() {
    if (!archiving) return
    try {
      await del(`/roles/${archiving.id}`)
      toast.success(t('recycle.moved', { days: 30 }))
      await client.invalidateQueries({ queryKey: ['roles'] })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setArchiving(null)
    }
  }

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('roles.title')}
          description={t('roles.description')}
          actions={
            <Button onClick={() => setOpen(true)}>
              <Plus /> {t('roles.new')}
            </Button>
          }
        />
        <DataTable
          columns={columns}
          data={roles.data?.data ?? []}
          loading={roles.isLoading}
          searchKey='name'
        />
      </Main>
      <NewRoleDialog open={open} onOpenChange={setOpen} />
      <ConfirmDialog
        open={archiving !== null}
        onOpenChange={(isOpen) => !isOpen && setArchiving(null)}
        title={t('roles.archive')}
        desc={archiving?.name ?? ''}
        confirmText={t('roles.archive')}
        destructive
        handleConfirm={() => void archive()}
      />
    </>
  )
}

const schema = z.object({
  name: z.string().trim().min(1).max(80),
  permissions: z.array(z.string()),
})

function NewRoleDialog({
  open,
  onOpenChange,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const catalog = useQuery({
    queryKey: ['catalog'],
    queryFn: () =>
      get<{ permissions: Record<string, string> }>('/access/catalog'),
    enabled: open,
  })
  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { name: '', permissions: [] },
  })
  const chosen = useWatch({ control: form.control, name: 'permissions' })

  async function onSubmit(values: z.infer<typeof schema>) {
    try {
      await post('/roles', { ...values, field_access: {} })
      toast.success(t('app.saved'))
      form.reset()
      onOpenChange(false)
      await client.invalidateQueries({ queryKey: ['roles'] })
    } catch (e) {
      showServerErrors(form, e)
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className='sm:max-w-lg'>
        <DialogHeader className='text-start'>
          <DialogTitle>{t('roles.new')}</DialogTitle>
          <DialogDescription>{t('roles.description')}</DialogDescription>
        </DialogHeader>
        <Form {...form}>
          <form
            onSubmit={form.handleSubmit(onSubmit)}
            className='grid gap-4'
            noValidate
          >
            <TextField
              control={form.control}
              name='name'
              label={t('roles.name')}
            />
            <fieldset className='grid max-h-64 gap-2 overflow-y-auto'>
              <FormLabel asChild>
                <legend>{t('roles.permissions')}</legend>
              </FormLabel>
              {Object.entries(catalog.data?.permissions ?? {}).map(
                ([key, label]) => (
                  <div key={key} className='flex items-center gap-2'>
                    <Checkbox
                      id={`perm-${key}`}
                      checked={chosen.includes(key)}
                      onCheckedChange={(v) =>
                        form.setValue(
                          'permissions',
                          v === true
                            ? [...chosen, key]
                            : chosen.filter((c) => c !== key)
                        )
                      }
                    />
                    <Label htmlFor={`perm-${key}`} className='font-normal'>
                      {label}
                    </Label>
                  </div>
                )
              )}
            </fieldset>
            <Button disabled={form.formState.isSubmitting}>
              {t('roles.create')}
            </Button>
          </form>
        </Form>
      </DialogContent>
    </Dialog>
  )
}
