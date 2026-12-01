import { useInfiniteQuery, useMutation } from '@tanstack/react-query'
import { type ColumnDef } from '@tanstack/react-table'
import { ShieldCheck } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, post } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { DataTable, DataTableColumnHeader } from '@/components/data-table'
import {
  type ActivityChange,
  formatActivityValue,
} from '@/features/activity/describe'
import { AdminPage } from './admin-page'
import { adminDateTime } from './format'

interface Row {
  id: number
  at: string
  actor: { name: string } | null
  school: string | null
  action: string
  subject: { type: string; id: string | null; label: string | null } | null
  changes: Record<string, ActivityChange>
  ip: string | null
}

export function AdminLog() {
  const { t } = useTranslation()
  const log = useInfiniteQuery({
    queryKey: ['platform', 'audit'],
    initialPageParam: null as number | null,
    queryFn: ({ pageParam }) =>
      get<{ data: Row[]; next_before: number | null }>(
        `/platform/audit${pageParam === null ? '' : `?before=${pageParam}`}`
      ),
    getNextPageParam: (last) => last.next_before,
  })
  const check = useMutation({
    mutationFn: () =>
      post<{ ok: boolean; checked: number; broken_at: number | null }>(
        '/platform/audit/verify'
      ),
    onSuccess: (r) =>
      r.ok
        ? toast.success(t('activity.checkOk', { count: r.checked }))
        : toast.error(t('admin.log.broken', { row: r.broken_at })),
    onError: (e) =>
      toast.error(e instanceof ApiError ? e.message : t('app.error')),
  })

  const columns: ColumnDef<Row>[] = [
    {
      id: 'at',
      accessorFn: (r) => r.at,
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('activity.when')} />
      ),
      cell: ({ row }) => (
        <span className='whitespace-nowrap'>
          {adminDateTime(row.original.at)}
        </span>
      ),
    },
    {
      id: 'who',
      accessorFn: (r) => r.actor?.name ?? t('admin.log.console'),
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('activity.who')} />
      ),
      meta: { className: 'hidden md:table-cell' },
    },
    {
      id: 'what',
      accessorFn: (r) =>
        `${t(`admin.log.actions.${r.action}`, { defaultValue: r.action })} ${r.subject?.label ?? ''}`,
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('activity.what')} />
      ),
      cell: ({ row, getValue }) => (
        <div className='space-y-1 whitespace-normal'>
          <p>{String(getValue())}</p>
          {row.original.school && (
            <p className='text-xs text-muted-foreground'>
              {row.original.school}
            </p>
          )}
          <dl className='text-xs text-muted-foreground'>
            {Object.entries(row.original.changes).map(([field, c]) => (
              <div key={field} className='flex flex-wrap gap-x-1'>
                <dt className='font-medium text-foreground'>{field}:</dt>
                <dd className='break-all'>
                  {'old' in c
                    ? `${formatActivityValue(c.old, t)} → ${formatActivityValue(c.new, t)}`
                    : formatActivityValue(c.new, t)}
                </dd>
              </div>
            ))}
          </dl>
        </div>
      ),
      enableHiding: false,
    },
    {
      id: 'ip',
      accessorFn: (r) => r.ip ?? '',
      header: () => t('activity.address'),
      enableSorting: false,
      meta: { className: 'hidden lg:table-cell' },
    },
  ]

  return (
    <AdminPage
      title={t('admin.log.title')}
      description={t('admin.log.description')}
      actions={
        <Button
          variant='outline'
          onClick={() => check.mutate()}
          disabled={check.isPending}
        >
          <ShieldCheck /> {t('activity.check')}
        </Button>
      }
    >
      <DataTable
        columns={columns}
        data={log.data?.pages.flatMap((p) => p.data) ?? []}
        loading={log.isLoading}
        searchKey='what'
        emptyText={t('activity.empty')}
      />
      {log.hasNextPage && (
        <Button
          variant='outline'
          className='self-center'
          onClick={() => void log.fetchNextPage()}
          disabled={log.isFetchingNextPage}
        >
          {t('activity.older')}
        </Button>
      )}
    </AdminPage>
  )
}
