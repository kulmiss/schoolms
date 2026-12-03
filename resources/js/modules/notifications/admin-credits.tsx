import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, get, post } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

interface CreditBook {
  balance: number
  lines: {
    kind: 'added' | 'used' | 'returned'
    change: number
    note: string | null
    at: string | null
  }[]
}

/** Super Admin: add (or take away) a school's SMS/WhatsApp credits (D119). */
export function AdminCredits({ school }: { school: string }) {
  const { t, i18n } = useTranslation()
  const client = useQueryClient()
  const key = ['platform', 'credits', school]
  const book = useQuery({
    queryKey: key,
    queryFn: () => get<CreditBook>(`/platform/schools/${school}/credits`),
  })
  const [amount, setAmount] = useState('')
  const [note, setNote] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | undefined>()

  async function add() {
    const value = Number(amount)
    if (!/^-?\d+$/.test(amount.trim()) || value === 0) {
      setError(t('notifications.admin.needAmount'))
      return
    }
    if (note.trim() === '') {
      setError(t('notifications.admin.needNote'))
      return
    }
    setBusy(true)
    try {
      client.setQueryData(
        key,
        await post<CreditBook>(`/platform/schools/${school}/credits`, {
          amount: value,
          note: note.trim(),
        })
      )
      setAmount('')
      setNote('')
      setError(undefined)
      toast.success(t('notifications.admin.added'))
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('notifications.admin.title')}</CardTitle>
      </CardHeader>
      <CardContent className='grid gap-3'>
        {book.data && (
          <p className='text-sm'>
            {t('notifications.school.balance', { count: book.data.balance })}
          </p>
        )}
        <form
          className='flex flex-wrap items-end gap-2'
          onSubmit={(e) => {
            e.preventDefault()
            void add()
          }}
        >
          <div className='grid gap-1'>
            <Label htmlFor='credit-amount'>
              {t('notifications.admin.amount')}
            </Label>
            <Input
              id='credit-amount'
              className='w-28'
              inputMode='numeric'
              value={amount}
              onChange={(e) => setAmount(e.target.value)}
            />
          </div>
          <div className='grid flex-1 gap-1'>
            <Label htmlFor='credit-note'>{t('notifications.admin.note')}</Label>
            <Input
              id='credit-note'
              maxLength={255}
              value={note}
              onChange={(e) => setNote(e.target.value)}
            />
          </div>
          <Button type='submit' disabled={busy}>
            {t('notifications.admin.add')}
          </Button>
        </form>
        {error && (
          <p className='text-sm text-destructive' role='alert'>
            {error}
          </p>
        )}
        {book.data && book.data.lines.length > 0 && (
          <ul className='divide-y text-sm'>
            {book.data.lines.slice(0, 10).map((l, i) => (
              <li key={i} className='flex gap-3 py-1'>
                <span className='w-14 text-end tabular-nums'>
                  {l.change > 0 ? `+${l.change}` : l.change}
                </span>
                <span>{t(`notifications.admin.kinds.${l.kind}`)}</span>
                <span className='text-muted-foreground'>{l.note}</span>
                <span className='ms-auto text-muted-foreground'>
                  {l.at
                    ? new Intl.DateTimeFormat(i18n.language, {
                        dateStyle: 'medium',
                      }).format(new Date(l.at))
                    : ''}
                </span>
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  )
}
