import { useState } from 'react'
import {
  useInfiniteQuery,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'
import { type ColumnDef } from '@tanstack/react-table'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, get, post } from '@/lib/api'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { DataTable, DataTableColumnHeader } from '@/components/data-table'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'

/** The word the owner types to delete forever (checked again by the server). */
export const CONFIRM_WORD = 'CONFIRM'

interface Kind {
  key: string
  label: string
  count: number
}

interface Item {
  id: string
  type: string
  label: string
  deleted_at: string
  deleted_by: string | null
  purge_on: string | null
  can_restore: boolean
  can_delete_forever: boolean
}

interface ItemPage {
  data: Item[]
  meta: { current_page: number; last_page: number; total: number }
}

export function RecycleBin() {
  const { t } = useTranslation()
  const { date, dateTime } = useDates()
  const client = useQueryClient()
  const [chosen, setChosen] = useState<string | null>(null)
  const [deleting, setDeleting] = useState<Item | null>(null)
  const [busy, setBusy] = useState<string | null>(null)

  const kinds = useQuery({
    queryKey: ['recycle', 'kinds'],
    queryFn: () => get<{ data: Kind[]; keep_days: number }>('/recycle-bin'),
  })
  // Open the first kind that holds something, so the bin never looks empty when it is not.
  const available = kinds.data?.data ?? []
  const kind =
    chosen ?? (available.find((k) => k.count > 0) ?? available[0])?.key ?? null

  const items = useInfiniteQuery({
    queryKey: ['recycle', 'items', kind],
    enabled: kind !== null,
    initialPageParam: 1,
    queryFn: ({ pageParam }) =>
      get<ItemPage>(`/recycle-bin/${kind}?page=${pageParam}`),
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page
        ? last.meta.current_page + 1
        : undefined,
  })

  /** Everything else may show the restored or deleted row: reload all but the session. */
  async function refresh() {
    await client.invalidateQueries({
      predicate: (q) => q.queryKey[0] !== 'session',
    })
  }

  async function restore(item: Item) {
    setBusy(item.id)
    try {
      await post(`/recycle-bin/${item.type}/${item.id}/restore`)
      toast.success(t('recycle.restored'))
      await refresh()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setBusy(null)
    }
  }

  const columns: ColumnDef<Item>[] = [
    {
      accessorKey: 'label',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('recycle.name')} />
      ),
      cell: ({ row }) => (
        <div className='whitespace-normal'>
          <span className='font-medium'>{row.original.label}</span>
          {/* Phones: the other columns are hidden, so show them here. */}
          <p className='text-xs text-muted-foreground md:hidden'>
            {dateTime(row.original.deleted_at)}
            {row.original.deleted_by && ` · ${row.original.deleted_by}`}
          </p>
        </div>
      ),
      enableHiding: false,
    },
    {
      accessorKey: 'deleted_at',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('recycle.deletedAt')} />
      ),
      cell: ({ row }) => (
        <span className='whitespace-nowrap'>
          {dateTime(row.original.deleted_at)}
        </span>
      ),
      meta: { className: 'hidden md:table-cell' },
    },
    {
      id: 'deleted_by',
      accessorFn: (row) => row.deleted_by ?? '',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('recycle.deletedBy')} />
      ),
      cell: ({ row }) => row.original.deleted_by ?? t('activity.empty_value'),
      meta: { className: 'hidden md:table-cell' },
    },
    {
      id: 'purge_on',
      accessorFn: (row) => row.purge_on ?? '',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('recycle.purgeOn')} />
      ),
      cell: ({ row }) =>
        row.original.purge_on ? (
          <span className='whitespace-nowrap'>
            {date(row.original.purge_on)}
          </span>
        ) : (
          <Badge variant='secondary'>{t('recycle.keptForever')}</Badge>
        ),
      meta: { className: 'hidden lg:table-cell' },
    },
    {
      id: 'actions',
      header: () => <span className='sr-only'>{t('ui.table.actions')}</span>,
      cell: ({ row }) => (
        <div className='flex flex-wrap justify-end gap-2'>
          {row.original.can_restore && (
            <Button
              size='sm'
              variant='outline'
              disabled={busy === row.original.id}
              onClick={() => void restore(row.original)}
            >
              {t('recycle.restore')}
            </Button>
          )}
          {row.original.can_delete_forever && (
            <Button
              size='sm'
              variant='ghost'
              className='text-destructive'
              onClick={() => setDeleting(row.original)}
            >
              {t('recycle.deleteForever')}
            </Button>
          )}
        </div>
      ),
      enableSorting: false,
      enableHiding: false,
    },
  ]

  const rows = items.data?.pages.flatMap((page) => page.data) ?? []

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('recycle.title')}
          description={t('recycle.description', {
            days: kinds.data?.keep_days ?? 30,
          })}
        />
        {(kinds.data?.data.length ?? 0) > 1 && kind !== null && (
          <Tabs value={kind} onValueChange={setChosen}>
            <TabsList
              aria-label={t('recycle.kind')}
              className='max-w-full justify-start overflow-x-auto'
            >
              {kinds.data?.data.map((k) => (
                <TabsTrigger key={k.key} value={k.key}>
                  {k.label}
                  <Badge variant='secondary' className='ms-1'>
                    {k.count}
                  </Badge>
                </TabsTrigger>
              ))}
            </TabsList>
          </Tabs>
        )}
        <DataTable
          columns={columns}
          data={rows}
          loading={kinds.isLoading || items.isLoading}
          searchKey='label'
          emptyText={t('recycle.empty')}
        />
        {items.hasNextPage && (
          <Button
            variant='outline'
            className='self-center'
            onClick={() => void items.fetchNextPage()}
            disabled={items.isFetchingNextPage}
          >
            {t('recycle.more')}
          </Button>
        )}
      </Main>
      {deleting && (
        <DeleteForeverDialog
          item={deleting}
          onClose={() => setDeleting(null)}
          onDeleted={refresh}
        />
      )}
    </>
  )
}

function DeleteForeverDialog({
  item,
  onClose,
  onDeleted,
}: {
  item: Item
  onClose: () => void
  onDeleted: () => Promise<void>
}) {
  const { t } = useTranslation()
  const [typed, setTyped] = useState('')
  const [loading, setLoading] = useState(false)

  async function confirm() {
    setLoading(true)
    try {
      await del(`/recycle-bin/${item.type}/${item.id}`, {
        confirm: typed.trim(),
      })
      toast.success(t('recycle.deleted'))
      onClose()
      await onDeleted()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setLoading(false)
    }
  }

  return (
    <ConfirmDialog
      open
      onOpenChange={(open) => !open && onClose()}
      title={t('recycle.deleteTitle', { label: item.label })}
      desc={t('recycle.deleteDesc', { word: CONFIRM_WORD })}
      confirmText={t('recycle.deleteForever')}
      destructive
      isLoading={loading}
      disabled={typed.trim() !== CONFIRM_WORD}
      handleConfirm={() => void confirm()}
    >
      <div className='space-y-2'>
        <Label htmlFor='confirm-word'>
          {t('recycle.typeLabel', { word: CONFIRM_WORD })}
        </Label>
        <Input
          id='confirm-word'
          value={typed}
          onChange={(e) => setTyped(e.target.value)}
          autoComplete='off'
          autoCapitalize='characters'
          spellCheck={false}
        />
      </div>
    </ConfirmDialog>
  )
}
