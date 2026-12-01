import { useState } from 'react'
import { z } from 'zod'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { type ColumnDef } from '@tanstack/react-table'
import { MailPlus, MoreHorizontal } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { get, patch, post } from '@/lib/api'
import { showServerErrors } from '@/lib/forms'
import { useCan } from '@/lib/session'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import {
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { DataTable, DataTableColumnHeader } from '@/components/data-table'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { TextField } from '@/features/auth/text-field'

export interface Member {
  id: string
  name: string
  username: string | null
  email: string | null
  phone: string | null
  status: 'active' | 'suspended' | 'invited'
  is_owner: boolean
  roles: { role: string; name: string; branch: string | null }[]
}

const INVITE_ROLES = [
  'principal',
  'vice_principal',
  'registrar',
  'accountant',
  'teacher',
  'parent',
  'student',
] as const

export function Members() {
  const { t } = useTranslation()
  const can = useCan()
  const client = useQueryClient()
  const [inviteOpen, setInviteOpen] = useState(false)
  const members = useQuery({
    queryKey: ['members'],
    queryFn: () => get<{ data: Member[] }>('/members'),
  })

  async function toggleStatus(member: Member) {
    await patch(`/members/${member.id}/status`, {
      status: member.status === 'active' ? 'suspended' : 'active',
    })
    toast.success(t('app.saved'))
    await client.invalidateQueries({ queryKey: ['members'] })
  }

  const columns: ColumnDef<Member>[] = [
    {
      accessorKey: 'name',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('members.name')} />
      ),
      cell: ({ row }) => (
        <div className='grid'>
          <span className='font-medium'>{row.original.name}</span>
          <span className='text-xs text-muted-foreground'>
            {[row.original.username, row.original.email, row.original.phone]
              .filter(Boolean)
              .join(' · ')}
          </span>
        </div>
      ),
      enableHiding: false,
    },
    {
      id: 'roles',
      accessorFn: (m) =>
        m.is_owner ? t('members.owner') : m.roles.map((r) => r.name).join(', '),
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('members.roles')} />
      ),
    },
    {
      accessorKey: 'status',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('members.status')} />
      ),
      cell: ({ row }) => (
        <Badge
          variant={row.original.status === 'active' ? 'secondary' : 'outline'}
        >
          {t(`members.${row.original.status}`, {
            defaultValue: row.original.status,
          })}
        </Badge>
      ),
      filterFn: (row, id, value: string[]) => value.includes(row.getValue(id)),
    },
    {
      id: 'actions',
      header: () => <span className='sr-only'>{t('ui.table.actions')}</span>,
      cell: ({ row }) =>
        can('members.manage') && !row.original.is_owner ? (
          <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
              <Button
                variant='ghost'
                className='flex h-8 w-8 p-0 data-[state=open]:bg-muted'
                aria-label={t('ui.table.actions')}
              >
                <MoreHorizontal className='h-4 w-4' />
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align='end' className='w-44'>
              <DropdownMenuItem onClick={() => void toggleStatus(row.original)}>
                {row.original.status === 'active'
                  ? t('members.suspend')
                  : t('members.activate')}
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        ) : null,
      enableSorting: false,
      enableHiding: false,
    },
  ]

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('members.title')}
          description={t('members.description')}
          actions={
            can('members.invite') && (
              <Button onClick={() => setInviteOpen(true)}>
                <MailPlus /> {t('members.invite')}
              </Button>
            )
          }
        />
        <DataTable
          columns={columns}
          data={members.data?.data ?? []}
          loading={members.isLoading}
          searchKey='name'
          searchPlaceholder={t('members.search')}
          emptyText={t('members.empty')}
          filters={[
            {
              columnId: 'status',
              title: t('members.status'),
              options: [
                { label: t('members.active'), value: 'active' },
                { label: t('members.suspended'), value: 'suspended' },
              ],
            },
          ]}
        />
      </Main>
      <InviteDialog open={inviteOpen} onOpenChange={setInviteOpen} />
    </>
  )
}

const inviteSchema = z.object({
  name: z.string().trim().min(1),
  email: z.string(),
  phone: z.string(),
  role: z.enum(INVITE_ROLES),
})

function InviteDialog({
  open,
  onOpenChange,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  const { t } = useTranslation()
  const [code, setCode] = useState<string | null>(null)
  const form = useForm<z.infer<typeof inviteSchema>>({
    resolver: zodResolver(inviteSchema),
    defaultValues: { name: '', email: '', phone: '', role: 'teacher' },
  })

  async function onSubmit(values: z.infer<typeof inviteSchema>) {
    try {
      const result = await post<{ code: string }>('/invitations', {
        ...values,
        email: values.email || null,
        phone: values.phone || null,
      })
      setCode(result.code)
    } catch (e) {
      showServerErrors(form, e)
    }
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(value) => {
        onOpenChange(value)
        if (!value) {
          setCode(null)
          form.reset()
        }
      }}
    >
      <DialogContent className='sm:max-w-md'>
        <DialogHeader className='text-start'>
          <DialogTitle>{t('members.inviteTitle')}</DialogTitle>
          <DialogDescription>{t('members.description')}</DialogDescription>
        </DialogHeader>
        {code ? (
          <p role='status' className='rounded-md bg-muted p-3 text-sm'>
            {t('members.inviteSent', { code })}
          </p>
        ) : (
          <Form {...form}>
            <form
              onSubmit={form.handleSubmit(onSubmit)}
              className='grid gap-3'
              noValidate
            >
              <TextField
                control={form.control}
                name='name'
                label={t('members.name')}
              />
              <TextField
                control={form.control}
                name='email'
                type='email'
                label={t('members.email')}
              />
              <TextField
                control={form.control}
                name='phone'
                type='tel'
                label={t('members.phone')}
              />
              <FormField
                control={form.control}
                name='role'
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>{t('members.role')}</FormLabel>
                    <Select value={field.value} onValueChange={field.onChange}>
                      <FormControl>
                        <SelectTrigger className='w-full'>
                          <SelectValue />
                        </SelectTrigger>
                      </FormControl>
                      <SelectContent>
                        {INVITE_ROLES.map((role) => (
                          <SelectItem key={role} value={role}>
                            {t(`roleNames.${role}`)}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    <FormMessage />
                  </FormItem>
                )}
              />
              <Button disabled={form.formState.isSubmitting}>
                {t('members.invite')}
              </Button>
            </form>
          </Form>
        )}
      </DialogContent>
    </Dialog>
  )
}
