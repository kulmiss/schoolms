import { useState } from 'react'
import {
  keepPreviousData,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useCan } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { certificatesApi, type Issue, openPdf } from './api'

const failed = (e: unknown, fallback: string) =>
  toast.error(e instanceof ApiError ? e.message : fallback)

export function GivenTab() {
  const { t } = useTranslation()
  const can = useCan()
  const client = useQueryClient()
  const dates = useDates()
  const [q, setQ] = useState('')
  const [kind, setKind] = useState('all')
  const [page, setPage] = useState(1)
  const [withdraw, setWithdraw] = useState<Issue | null>(null)
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)
  const params = {
    q: q.trim(),
    kind: kind === 'all' ? undefined : kind,
    page,
  }
  const list = useQuery({
    queryKey: ['certificates', 'list', params],
    queryFn: () => certificatesApi.list(params),
    placeholderData: keepPreviousData,
  })

  async function print(issue: Issue) {
    try {
      await openPdf(certificatesApi.pdfPath([issue.id]))
    } catch (e) {
      failed(e, t('app.error'))
    }
  }

  async function confirmWithdraw() {
    if (!withdraw) return
    setBusy(true)
    try {
      await certificatesApi.revoke(withdraw.id, reason.trim())
      toast.success(t('certificates.withdrawnDone'))
      setWithdraw(null)
      setReason('')
      await client.invalidateQueries({ queryKey: ['certificates', 'list'] })
    } catch (e) {
      failed(e, t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  const data = list.data

  return (
    <div className='grid gap-4'>
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='given-find'>{t('certificates.find')}</Label>
          <Input
            id='given-find'
            className='w-64'
            value={q}
            onChange={(e) => {
              setQ(e.target.value)
              setPage(1)
            }}
          />
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='given-kind'>{t('certificates.paper')}</Label>
          <Select
            value={kind}
            onValueChange={(v) => {
              setKind(v)
              setPage(1)
            }}
          >
            <SelectTrigger id='given-kind' className='w-40'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value='all'>{t('certificates.allKinds')}</SelectItem>
              <SelectItem value='certificate'>
                {t('certificates.kind.certificate')}
              </SelectItem>
              <SelectItem value='letter'>
                {t('certificates.kind.letter')}
              </SelectItem>
            </SelectContent>
          </Select>
        </div>
      </div>
      {data && data.data.length === 0 ? (
        <p className='text-muted-foreground'>{t('certificates.none')}</p>
      ) : (
        <div className='overflow-x-auto rounded-md border'>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t('certificates.number')}</TableHead>
                <TableHead>{t('certificates.student')}</TableHead>
                <TableHead>{t('certificates.paper')}</TableHead>
                <TableHead>{t('certificates.date')}</TableHead>
                <TableHead />
              </TableRow>
            </TableHeader>
            <TableBody>
              {data?.data.map((i) => (
                <TableRow key={i.id}>
                  <TableCell className='font-medium tabular-nums'>
                    {i.number}
                    {i.revoked && (
                      <Badge
                        variant='destructive'
                        className='ms-2'
                        title={i.revoked.reason ?? ''}
                      >
                        {t('certificates.withdrawn')}
                      </Badge>
                    )}
                  </TableCell>
                  <TableCell>
                    <div>{i.student.name}</div>
                    <div className='text-xs text-muted-foreground'>
                      {i.student.number}
                    </div>
                  </TableCell>
                  <TableCell>{i.title}</TableCell>
                  <TableCell className='whitespace-nowrap'>
                    {dates.day(i.issued_on)}
                  </TableCell>
                  <TableCell className='text-end whitespace-nowrap'>
                    <Button
                      size='sm'
                      variant='outline'
                      aria-label={t('certificates.printFor', {
                        number: i.number,
                      })}
                      onClick={() => void print(i)}
                    >
                      {t('certificates.print')}
                    </Button>
                    {can('certificates.issue') && !i.revoked && (
                      <Button
                        size='sm'
                        variant='ghost'
                        className='ms-1'
                        aria-label={t('certificates.withdrawFor', {
                          number: i.number,
                        })}
                        onClick={() => setWithdraw(i)}
                      >
                        {t('certificates.withdraw')}
                      </Button>
                    )}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
      {data && data.meta.last_page > 1 && (
        <div className='flex items-center gap-2'>
          <Button
            size='sm'
            variant='outline'
            disabled={page <= 1}
            onClick={() => setPage((p) => p - 1)}
          >
            {t('certificates.previous')}
          </Button>
          <span className='text-sm'>
            {t('certificates.page', {
              page: data.meta.page,
              last: data.meta.last_page,
            })}
          </span>
          <Button
            size='sm'
            variant='outline'
            disabled={page >= data.meta.last_page}
            onClick={() => setPage((p) => p + 1)}
          >
            {t('certificates.next')}
          </Button>
        </div>
      )}
      <ConfirmDialog
        open={withdraw !== null}
        onOpenChange={(o) => {
          if (!o) {
            setWithdraw(null)
            setReason('')
          }
        }}
        title={t('certificates.withdrawFor', { number: withdraw?.number })}
        desc={t('certificates.withdrawHelp')}
        confirmText={t('certificates.withdraw')}
        destructive
        isLoading={busy}
        disabled={reason.trim() === ''}
        handleConfirm={() => void confirmWithdraw()}
      >
        <div className='grid gap-1'>
          <Label htmlFor='withdraw-reason'>{t('certificates.reason')}</Label>
          <Input
            id='withdraw-reason'
            value={reason}
            maxLength={255}
            onChange={(e) => setReason(e.target.value)}
          />
        </div>
      </ConfirmDialog>
    </div>
  )
}
