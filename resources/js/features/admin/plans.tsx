import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { type ColumnDef } from '@tanstack/react-table'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, patch } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Switch } from '@/components/ui/switch'
import { DataTable, DataTableColumnHeader } from '@/components/data-table'
import { AdminPage } from './admin-page'

const LIMITS = [
  'max_students',
  'max_branches',
  'max_staff',
  'storage_mb',
] as const
type Limit = (typeof LIMITS)[number]

interface Plan extends Record<Limit, number | null> {
  key: string
  name: string
  is_active: boolean
  schools: number
}

export function AdminPlans() {
  const { t } = useTranslation()
  const [editing, setEditing] = useState<Plan | null>(null)
  const plans = useQuery({
    queryKey: ['platform', 'plans'],
    queryFn: () => get<{ data: Plan[] }>('/platform/plans'),
  })
  const unlimited = t('admin.plans.unlimited')

  const columns: ColumnDef<Plan>[] = [
    {
      accessorKey: 'name',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('admin.plans.name')} />
      ),
      cell: ({ row }) => (
        <span className='font-medium'>
          {row.original.name}{' '}
          {!row.original.is_active && (
            <Badge variant='outline'>{t('admin.plans.off')}</Badge>
          )}
        </span>
      ),
      enableHiding: false,
    },
    ...LIMITS.map((limit): ColumnDef<Plan> => ({
      id: limit,
      accessorFn: (r) => r[limit] ?? Number.MAX_SAFE_INTEGER,
      header: ({ column }) => (
        <DataTableColumnHeader
          column={column}
          title={t(`admin.plans.${limit}`)}
        />
      ),
      cell: ({ row }) => row.original[limit] ?? unlimited,
      meta: {
        className: limit === 'max_branches' ? '' : 'hidden md:table-cell',
      },
    })),
    {
      accessorKey: 'schools',
      header: ({ column }) => (
        <DataTableColumnHeader
          column={column}
          title={t('admin.schools.title')}
        />
      ),
    },
    {
      id: 'actions',
      header: () => <span className='sr-only'>{t('ui.table.actions')}</span>,
      cell: ({ row }) => (
        <Button
          size='sm'
          variant='outline'
          onClick={() => setEditing(row.original)}
        >
          {t('admin.plans.edit')}
        </Button>
      ),
      enableSorting: false,
      enableHiding: false,
    },
  ]

  return (
    <AdminPage
      title={t('admin.plans.title')}
      description={t('admin.plans.description')}
    >
      <DataTable
        columns={columns}
        data={plans.data?.data ?? []}
        loading={plans.isLoading}
      />
      {editing && (
        <EditPlan
          key={editing.key}
          plan={editing}
          onClose={() => setEditing(null)}
        />
      )}
    </AdminPage>
  )
}

function EditPlan({ plan, onClose }: { plan: Plan; onClose: () => void }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [name, setName] = useState(plan.name)
  const [active, setActive] = useState(plan.is_active)
  const [limits, setLimits] = useState<Record<Limit, string>>(
    () =>
      Object.fromEntries(
        LIMITS.map((l) => [l, plan[l] === null ? '' : String(plan[l])])
      ) as Record<Limit, string>
  )
  const [saving, setSaving] = useState(false)

  async function save() {
    setSaving(true)
    try {
      await patch(`/platform/plans/${plan.key}`, {
        name: name.trim(),
        is_active: active,
        // Empty box = no limit.
        ...Object.fromEntries(
          LIMITS.map((l) => [
            l,
            limits[l].trim() === '' ? null : Number(limits[l]),
          ])
        ),
      })
      toast.success(t('app.saved'))
      await client.invalidateQueries({ queryKey: ['platform'] })
      onClose()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>
            {t('admin.plans.editTitle', { name: plan.name })}
          </DialogTitle>
          <DialogDescription>{t('admin.plans.emptyMeans')}</DialogDescription>
        </DialogHeader>
        <div className='space-y-4'>
          <div className='space-y-2'>
            <Label htmlFor='plan-name'>{t('admin.plans.name')}</Label>
            <Input
              id='plan-name'
              value={name}
              onChange={(e) => setName(e.target.value)}
            />
          </div>
          <div className='grid grid-cols-2 gap-4'>
            {LIMITS.map((l) => (
              <div key={l} className='space-y-2'>
                <Label htmlFor={`plan-${l}`}>{t(`admin.plans.${l}`)}</Label>
                <Input
                  id={`plan-${l}`}
                  type='number'
                  inputMode='numeric'
                  min={1}
                  value={limits[l]}
                  placeholder={t('admin.plans.unlimited')}
                  onChange={(e) =>
                    setLimits({ ...limits, [l]: e.target.value })
                  }
                />
              </div>
            ))}
          </div>
          <div className='flex items-center gap-2'>
            <Switch
              id='plan-active'
              checked={active}
              onCheckedChange={setActive}
            />
            <Label htmlFor='plan-active'>{t('admin.plans.active')}</Label>
          </div>
        </div>
        <DialogFooter>
          <Button variant='outline' onClick={onClose}>
            {t('app.cancel')}
          </Button>
          <Button
            onClick={() => void save()}
            disabled={saving || name.trim().length < 2}
          >
            {t('app.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
