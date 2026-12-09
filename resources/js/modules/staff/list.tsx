import { useEffect, useState } from 'react'
import { useInfiniteQuery } from '@tanstack/react-query'
import { Link } from '@tanstack/react-router'
import { type ColumnDef } from '@tanstack/react-table'
import { useTranslation } from 'react-i18next'
import { get } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { DataTable, DataTableColumnHeader } from '@/components/data-table'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { type StaffRow } from './api'

interface Page {
  data: StaffRow[]
  meta: { current_page: number; last_page: number; total: number }
}

export function StaffPage() {
  const { t } = useTranslation()
  const [typed, setTyped] = useState('')
  const [search, setSearch] = useState('')

  useEffect(() => {
    const id = setTimeout(() => setSearch(typed.trim()), 300)
    return () => clearTimeout(id)
  }, [typed])

  const staff = useInfiniteQuery({
    queryKey: ['staff', 'list', search],
    initialPageParam: 1,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ page: String(pageParam) })
      if (search) params.set('search', search)
      return get<Page>(`/staff?${params.toString()}`)
    },
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page
        ? last.meta.current_page + 1
        : undefined,
  })

  const columns: ColumnDef<StaffRow>[] = [
    {
      accessorKey: 'name',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('staff.name')} />
      ),
      cell: ({ row }) => (
        <div className='whitespace-normal'>
          <Link
            to='/staff/$id'
            params={{ id: row.original.id }}
            className='font-medium underline-offset-4 hover:underline'
          >
            {row.original.name}
          </Link>
          <p className='text-xs text-muted-foreground'>
            {row.original.staff_no}
            <span className='sm:hidden'>
              {row.original.job_title && ` · ${row.original.job_title}`}
            </span>
          </p>
        </div>
      ),
      enableHiding: false,
    },
    {
      accessorKey: 'job_title',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('staff.jobTitle')} />
      ),
      cell: ({ row }) => row.original.job_title ?? '—',
      meta: { className: 'hidden sm:table-cell' },
    },
    {
      accessorKey: 'department',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('staff.department')} />
      ),
      cell: ({ row }) => row.original.department ?? '—',
      meta: { className: 'hidden md:table-cell' },
    },
    {
      id: 'roles',
      accessorFn: (r) => r.roles.join(', '),
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('staff.roles')} />
      ),
      cell: ({ row }) => (
        <div className='flex flex-wrap gap-1'>
          {row.original.roles.map((r) => (
            <Badge key={r} variant='secondary'>
              {r}
            </Badge>
          ))}
        </div>
      ),
      meta: { className: 'hidden md:table-cell' },
    },
  ]

  const total = staff.data?.pages[0]?.meta.total ?? 0

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('staff.title')}
          description={t('staff.description', { count: total })}
        />
        <p className='text-sm text-muted-foreground'>{t('staff.howToAdd')}</p>
        <Input
          value={typed}
          onChange={(e) => setTyped(e.target.value)}
          placeholder={t('staff.search')}
          aria-label={t('staff.search')}
          className='w-full sm:w-72'
        />
        <DataTable
          columns={columns}
          data={staff.data?.pages.flatMap((p) => p.data) ?? []}
          loading={staff.isLoading}
          emptyText={t('staff.empty')}
        />
        {staff.hasNextPage && (
          <Button
            variant='outline'
            className='self-center'
            onClick={() => void staff.fetchNextPage()}
            disabled={staff.isFetchingNextPage}
          >
            {t('recycle.more')}
          </Button>
        )}
      </Main>
    </>
  )
}
