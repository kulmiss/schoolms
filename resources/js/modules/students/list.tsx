import { useEffect, useState } from 'react'
import { useInfiniteQuery } from '@tanstack/react-query'
import { Link } from '@tanstack/react-router'
import { type ColumnDef } from '@tanstack/react-table'
import { HeartPulse, Plus } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { get } from '@/lib/api'
import { useCan } from '@/lib/session'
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
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { AddStudentDialog } from './add-student'
import { type StudentRow, useFormOptions } from './api'
import { useToday } from './fields'

interface Page {
  data: StudentRow[]
  meta: { current_page: number; last_page: number; total: number }
}

export function StatusBadge({ status }: { status: StudentRow['status'] }) {
  const { t } = useTranslation()
  return (
    <Badge variant={status === 'active' ? 'secondary' : 'outline'}>
      {t(`students.statuses.${status}`)}
    </Badge>
  )
}

export function StudentsPage() {
  const { t } = useTranslation()
  const canManage = useCan()('students.manage')
  const today = useToday()
  const options = useFormOptions()
  const [adding, setAdding] = useState(false)
  const [typed, setTyped] = useState('')
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('active')
  const [section, setSection] = useState('all')

  useEffect(() => {
    const id = setTimeout(() => setSearch(typed.trim()), 300)
    return () => clearTimeout(id)
  }, [typed])

  const students = useInfiniteQuery({
    queryKey: ['students', 'list', search, status, section],
    initialPageParam: 1,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ page: String(pageParam), status })
      if (search) params.set('search', search)
      if (section !== 'all') params.set('section', section)
      return get<Page>(`/students?${params.toString()}`)
    },
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page
        ? last.meta.current_page + 1
        : undefined,
  })

  const columns: ColumnDef<StudentRow>[] = [
    {
      accessorKey: 'name',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('students.name')} />
      ),
      cell: ({ row }) => (
        <div className='whitespace-normal'>
          <Link
            to='/students/$id'
            params={{ id: row.original.id }}
            className='font-medium underline-offset-4 hover:underline'
          >
            {row.original.name}
          </Link>
          {row.original.medical_alert && (
            <HeartPulse
              className='ms-1 inline size-4 text-destructive'
              role='img'
              aria-label={t('students.medicalAlert')}
            />
          )}
          <p className='text-xs text-muted-foreground'>
            {row.original.student_no}
            <span className='sm:hidden'>
              {row.original.section && ` · ${row.original.section.name}`}
            </span>
          </p>
        </div>
      ),
      enableHiding: false,
    },
    {
      id: 'section',
      accessorFn: (r) => r.section?.name ?? '',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('students.section')} />
      ),
      cell: ({ row }) => row.original.section?.name ?? t('students.noSection'),
      meta: { className: 'hidden sm:table-cell' },
    },
    {
      accessorKey: 'gender',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('students.gender')} />
      ),
      cell: ({ row }) =>
        row.original.gender
          ? t(`students.genders.${row.original.gender}`)
          : '—',
      meta: { className: 'hidden md:table-cell' },
    },
    {
      accessorKey: 'status',
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={t('students.status')} />
      ),
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
  ]

  const total = students.data?.pages[0]?.meta.total ?? 0

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('students.title')}
          description={t('students.description', { count: total })}
          actions={
            canManage && (
              <Button onClick={() => setAdding(true)}>
                <Plus /> {t('students.add')}
              </Button>
            )
          }
        />
        <div className='flex flex-wrap items-center gap-2'>
          <Input
            value={typed}
            onChange={(e) => setTyped(e.target.value)}
            placeholder={t('students.search')}
            aria-label={t('students.search')}
            className='w-full sm:w-72'
          />
          <Select value={status} onValueChange={setStatus}>
            <SelectTrigger className='w-36' aria-label={t('students.status')}>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {['active', 'left', 'alumni', 'all'].map((s) => (
                <SelectItem key={s} value={s}>
                  {s === 'all'
                    ? t('students.everyone')
                    : t(`students.statuses.${s}`)}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <Select value={section} onValueChange={setSection}>
            <SelectTrigger className='w-44' aria-label={t('students.section')}>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value='all'>{t('students.allSections')}</SelectItem>
              {options.data?.sections.map((s) => (
                <SelectItem key={s.id} value={s.id}>
                  {s.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <DataTable
          columns={columns}
          data={students.data?.pages.flatMap((p) => p.data) ?? []}
          loading={students.isLoading}
          emptyText={t('students.empty')}
        />
        {students.hasNextPage && (
          <Button
            variant='outline'
            className='self-center'
            onClick={() => void students.fetchNextPage()}
            disabled={students.isFetchingNextPage}
          >
            {t('recycle.more')}
          </Button>
        )}
      </Main>
      <AddStudentDialog open={adding} onOpenChange={setAdding} today={today} />
    </>
  )
}
