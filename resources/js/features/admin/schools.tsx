import { useEffect, useState } from 'react'
import { useInfiniteQuery, useQuery } from '@tanstack/react-query'
import { Link } from '@tanstack/react-router'
import { type ColumnDef } from '@tanstack/react-table'
import { useTranslation } from 'react-i18next'
import { get } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { DataTable, DataTableColumnHeader } from '@/components/data-table'
import { AdminPage } from './admin-page'
import { adminDate } from './format'
import { StatusBadge } from './status-badge'
import { type AdminSchool, type Overview } from './types'

interface Page {
  data: AdminSchool[]
  meta: { current_page: number; last_page: number; total: number }
}

const STATUSES = ['active', 'read_only', 'suspended', 'closed'] as const

export function AdminSchools() {
  const { t } = useTranslation()
  const [typed, setTyped] = useState('')
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('all')
  const [plan, setPlan] = useState('all')

  // Ask the server only after typing stops for a moment.
  useEffect(() => {
    const id = setTimeout(() => setSearch(typed.trim()), 300)
    return () => clearTimeout(id)
  }, [typed])

  const plans = useQuery({
    queryKey: ['platform', 'overview'],
    queryFn: () => get<Overview>('/platform/overview'),
  })

  const schools = useInfiniteQuery({
    queryKey: ['platform', 'schools', search, status, plan],
    initialPageParam: 1,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ page: String(pageParam) })
      if (search) params.set('search', search)
      if (status !== 'all') params.set('status', status)
      if (plan !== 'all') params.set('plan', plan)
      return get<Page>(`/platform/schools?${params.toString()}`)
    },
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page
        ? last.meta.current_page + 1
        : undefined,
  })

  const columns: ColumnDef<AdminSchool>[] = [
    {
      accessorKey: 'name',
      header: ({ column }) => (
        <DataTableColumnHeader
          column={column}
          title={t('admin.schools.name')}
        />
      ),
      cell: ({ row }) => (
        <div className='whitespace-normal'>
          <Link
            to='/admin/schools/$id'
            params={{ id: row.original.id }}
            className='font-medium underline-offset-4 hover:underline'
          >
            {row.original.name}
          </Link>{' '}
          {row.original.is_demo && (
            <Badge variant='outline'>{t('admin.schools.demo')}</Badge>
          )}
          <p className='text-xs text-muted-foreground'>
            {row.original.code} · {row.original.country ?? '—'}
          </p>
        </div>
      ),
      enableHiding: false,
    },
    {
      id: 'plan',
      accessorFn: (r) => r.plan?.name ?? '',
      header: ({ column }) => (
        <DataTableColumnHeader
          column={column}
          title={t('admin.schools.plan')}
        />
      ),
    },
    {
      accessorKey: 'status',
      header: ({ column }) => (
        <DataTableColumnHeader
          column={column}
          title={t('admin.schools.status')}
        />
      ),
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      accessorKey: 'people',
      header: ({ column }) => (
        <DataTableColumnHeader
          column={column}
          title={t('admin.schools.people')}
        />
      ),
      meta: { className: 'hidden sm:table-cell' },
    },
    {
      id: 'owner',
      accessorFn: (r) => r.owner?.email ?? r.owner?.name ?? '',
      header: ({ column }) => (
        <DataTableColumnHeader
          column={column}
          title={t('admin.schools.owner')}
        />
      ),
      meta: { className: 'hidden lg:table-cell' },
    },
    {
      id: 'created',
      accessorFn: (r) => r.created_at ?? '',
      header: ({ column }) => (
        <DataTableColumnHeader
          column={column}
          title={t('admin.schools.created')}
        />
      ),
      cell: ({ row }) => adminDate(row.original.created_at),
      meta: { className: 'hidden md:table-cell' },
    },
  ]

  const rows = schools.data?.pages.flatMap((p) => p.data) ?? []

  return (
    <AdminPage
      title={t('admin.schools.title')}
      description={t('admin.schools.description', {
        count: schools.data?.pages[0]?.meta.total ?? 0,
      })}
    >
      <div className='flex flex-wrap items-center gap-2'>
        <Input
          value={typed}
          onChange={(e) => setTyped(e.target.value)}
          placeholder={t('admin.schools.search')}
          aria-label={t('admin.schools.search')}
          className='w-full sm:w-72'
        />
        <Select value={status} onValueChange={setStatus}>
          <SelectTrigger
            className='w-40'
            aria-label={t('admin.schools.status')}
          >
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value='all'>
              {t('admin.schools.allStatuses')}
            </SelectItem>
            {STATUSES.map((s) => (
              <SelectItem key={s} value={s}>
                {t(`admin.status.${s}`)}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Select value={plan} onValueChange={setPlan}>
          <SelectTrigger className='w-40' aria-label={t('admin.schools.plan')}>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value='all'>{t('admin.schools.allPlans')}</SelectItem>
            {plans.data?.by_plan.map((p) => (
              <SelectItem key={p.key} value={p.key}>
                {p.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      <DataTable
        columns={columns}
        data={rows}
        loading={schools.isLoading}
        emptyText={t('admin.schools.empty')}
      />
      {schools.hasNextPage && (
        <Button
          variant='outline'
          className='self-center'
          onClick={() => void schools.fetchNextPage()}
          disabled={schools.isFetchingNextPage}
        >
          {t('recycle.more')}
        </Button>
      )}
    </AdminPage>
  )
}
