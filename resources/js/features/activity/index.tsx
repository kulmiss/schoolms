import { useState } from 'react'
import {
  useInfiniteQuery,
  useMutation,
  useQueryClient,
} from '@tanstack/react-query'
import { type ColumnDef } from '@tanstack/react-table'
import { ShieldCheck } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, post } from '@/lib/api'
import { useMe } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Button } from '@/components/ui/button'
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
import {
  type ActivityChange,
  type ActivityRow,
  describeActivity,
  formatActivityValue,
} from './describe'

interface ActivityPage {
  data: ActivityRow[]
  next_before: number | null
}

const TYPES = [
  'school',
  'branch',
  'role',
  'membership',
  'invitation',
  'setting',
] as const

export function ActivityLog() {
  const { t } = useTranslation()
  const { dateTime } = useDates()
  const isOwner = useMe()?.access?.is_owner === true
  const client = useQueryClient()
  const [type, setType] = useState<string>('all')

  const log = useInfiniteQuery({
    queryKey: ['activity', type],
    initialPageParam: null as number | null,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams()
      if (type !== 'all') params.set('type', type)
      if (pageParam !== null) params.set('before', String(pageParam))
      const query = params.toString()
      return get<ActivityPage>(`/activity${query ? `?${query}` : ''}`)
    },
    getNextPageParam: (last) => last.next_before,
  })

  const check = useMutation({
    mutationFn: () =>
      post<{ ok: boolean; checked: number; broken_at: number | null }>(
        '/activity/verify'
      ),
    onSuccess: (result) => {
      if (result.ok) {
        toast.success(t('activity.checkOk', { count: result.checked }))
      } else {
        toast.error(t('activity.checkBroken', { row: result.broken_at }))
      }
      void client.invalidateQueries({ queryKey: ['activity'] })
    },
    onError: (e) =>
      toast.error(e instanceof ApiError ? e.message : t('app.error')),
  })

  const rows = log.data?.pages.flatMap((page) => page.data) ?? []

  const columns: ColumnDef<ActivityRow>[] = [
    {
      id: 'when',
      accessorFn: (row) => row.at,
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('activity.when')} />
      ),
      cell: ({ row }) => (
        <time dateTime={row.original.at} className='whitespace-nowrap'>
          {dateTime(row.original.at)}
        </time>
      ),
      // Phones show when and who under the sentence instead.
      meta: { className: 'hidden md:table-cell' },
    },
    {
      id: 'who',
      accessorFn: (row) => row.actor?.name ?? t('activity.system'),
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('activity.who')} />
      ),
      meta: { className: 'hidden md:table-cell' },
    },
    {
      id: 'what',
      accessorFn: (row) => describeActivity(row, t),
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('activity.what')} />
      ),
      cell: ({ row, getValue }) => (
        <div className='space-y-1 whitespace-normal'>
          <p>{String(getValue())}</p>
          <p className='text-xs text-muted-foreground md:hidden'>
            {row.original.actor?.name ?? t('activity.system')} ·{' '}
            <time dateTime={row.original.at}>{dateTime(row.original.at)}</time>
          </p>
          <Changes changes={row.original.changes} />
        </div>
      ),
      enableHiding: false,
    },
    ...(isOwner
      ? [
          {
            id: 'ip',
            accessorFn: (row: ActivityRow) => row.ip ?? '',
            header: () => t('activity.address'),
            enableSorting: false,
            meta: { className: 'hidden lg:table-cell' },
          } satisfies ColumnDef<ActivityRow>,
        ]
      : []),
  ]

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('activity.title')}
          description={t('activity.description')}
          actions={
            <Button
              variant='outline'
              onClick={() => check.mutate()}
              disabled={check.isPending}
            >
              <ShieldCheck /> {t('activity.check')}
            </Button>
          }
        />
        <div className='flex items-center gap-2'>
          <span className='text-sm text-muted-foreground' id='activity-type'>
            {t('activity.show')}
          </span>
          <Select value={type} onValueChange={setType}>
            <SelectTrigger className='w-48' aria-labelledby='activity-type'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value='all'>{t('activity.all')}</SelectItem>
              {TYPES.map((key) => (
                <SelectItem key={key} value={key}>
                  {t(`activity.types.${key}`)}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <DataTable
          columns={columns}
          data={rows}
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
      </Main>
    </>
  )
}

function Changes({ changes }: { changes: Record<string, ActivityChange> }) {
  const { t } = useTranslation()
  const entries = Object.entries(changes)
  if (entries.length === 0) return null

  return (
    <details className='text-xs text-muted-foreground'>
      <summary className='cursor-pointer select-none'>
        {t('activity.details')}
      </summary>
      <dl className='mt-1 space-y-0.5'>
        {entries.map(([field, change]) => (
          <div key={field} className='flex flex-wrap gap-x-1'>
            <dt className='font-medium text-foreground'>
              {t(`activity.fields.${field}`, { defaultValue: field })}:
            </dt>
            <dd className='break-all'>
              {change.masked
                ? t('activity.hidden')
                : 'old' in change
                  ? `${formatActivityValue(change.old, t)} → ${formatActivityValue(change.new, t)}`
                  : formatActivityValue(change.new, t)}
            </dd>
          </div>
        ))}
      </dl>
    </details>
  )
}
