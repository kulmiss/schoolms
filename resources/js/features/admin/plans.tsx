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
import { centsToText, textToCents, usd } from '@/features/billing/billing-api'
import { AdminPage } from './admin-page'

const LIMITS = [
  'max_students',
  'max_branches',
  'max_staff',
  'storage_mb',
] as const
type Limit = (typeof LIMITS)[number]

/** Monthly prices in US cents per price region; null = not sold there / no packs. */
const PRICES = ['price_a', 'price_b', 'price_c'] as const
const PACKS = ['pack_a', 'pack_b', 'pack_c'] as const
type PriceField = (typeof PRICES)[number] | (typeof PACKS)[number]

interface Plan
  extends Record<Limit, number | null>, Record<PriceField, number | null> {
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
      id: 'prices',
      header: () => t('admin.plans.prices'),
      cell: ({ row }) =>
        PRICES.every((f) => row.original[f] === null) ? (
          <span className='text-muted-foreground'>
            {t('admin.plans.noPrice')}
          </span>
        ) : (
          <span className='whitespace-nowrap'>
            {PRICES.map((f) => {
              const cents = row.original[f]
              return `${f.slice(-1).toUpperCase()} ${cents === null ? '—' : usd(cents)}`
            }).join(' · ')}
          </span>
        ),
      enableSorting: false,
      meta: { className: 'hidden lg:table-cell' },
    },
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
  const [prices, setPrices] = useState<Record<PriceField, string>>(
    () =>
      Object.fromEntries(
        [...PRICES, ...PACKS].map((f) => [
          f,
          plan[f] === null ? '' : centsToText(plan[f]),
        ])
      ) as Record<PriceField, string>
  )
  const [saving, setSaving] = useState(false)
  const isFree = plan.key === 'free'
  // Empty = not sold; anything else must be a real amount above 0.
  const badPrice = [...PRICES, ...PACKS].some((f) => {
    const text = prices[f].trim()
    if (text === '') return false
    const cents = textToCents(text)
    return cents === null || cents < 1
  })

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
        ...(isFree
          ? {}
          : Object.fromEntries(
              [...PRICES, ...PACKS].map((f) => [
                f,
                prices[f].trim() === '' ? null : textToCents(prices[f]),
              ])
            )),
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
      <DialogContent className='max-h-[90svh] overflow-y-auto'>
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
          {!isFree &&
            (
              [
                ['prices', PRICES],
                ['packPrices', PACKS],
              ] as const
            ).map(([title, fields]) => (
              <fieldset key={title} className='space-y-2'>
                <legend className='text-sm font-medium'>
                  {t(`admin.plans.${title}`)}
                </legend>
                <div className='grid grid-cols-3 gap-2'>
                  {fields.map((f) => (
                    <div key={f} className='min-w-0 space-y-1'>
                      <Label htmlFor={`plan-${f}`} className='text-xs'>
                        {t(`admin.plans.${f}`)}
                      </Label>
                      <Input
                        id={`plan-${f}`}
                        inputMode='decimal'
                        value={prices[f]}
                        placeholder={t('admin.plans.noPrice')}
                        onChange={(e) =>
                          setPrices({ ...prices, [f]: e.target.value })
                        }
                      />
                    </div>
                  ))}
                </div>
              </fieldset>
            ))}
          {!isFree && (
            <p
              className={
                badPrice
                  ? 'text-sm text-destructive'
                  : 'text-sm text-muted-foreground'
              }
            >
              {badPrice
                ? t('admin.plans.badPrice')
                : t('admin.plans.emptyPrice')}
            </p>
          )}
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
            disabled={saving || name.trim().length < 2 || badPrice}
          >
            {t('app.save')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
