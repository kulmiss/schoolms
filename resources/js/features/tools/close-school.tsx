import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, get, post } from '@/lib/api'
import { useDates } from '@/lib/use-dates'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'

interface Pending {
  id: string
  reason: string
  created_at: string
}

/** The owner asks SchoolMS to close the school (brief); Super Admin decides (D170). */
export function CloseSchool({ code }: { code: string }) {
  const { t } = useTranslation()
  const dates = useDates()
  const client = useQueryClient()
  const state = useQuery({
    queryKey: ['closure'],
    queryFn: () => get<{ request: Pending | null }>('/closure'),
  })
  const [reason, setReason] = useState('')
  const [typed, setTyped] = useState('')
  const [saving, setSaving] = useState(false)

  async function run(work: () => Promise<unknown>, done: string) {
    setSaving(true)
    try {
      await work()
      toast.success(done)
      setReason('')
      setTyped('')
      await client.invalidateQueries({ queryKey: ['closure'] })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setSaving(false)
    }
  }

  const pending = state.data?.request ?? null

  return (
    <section aria-labelledby='close-title' className='space-y-3'>
      <h4 id='close-title' className='font-medium'>
        {t('closure.title')}
      </h4>
      {!state.data ? (
        <p role='status'>{t('app.loading')}</p>
      ) : pending ? (
        <>
          <p role='status' className='text-sm'>
            {t('closure.pending', { date: dates.date(pending.created_at) })}
          </p>
          <Button
            variant='outline'
            disabled={saving}
            onClick={() =>
              void run(() => del('/closure'), t('closure.withdrawn'))
            }
          >
            {t('closure.withdraw')}
          </Button>
        </>
      ) : (
        <>
          <p className='text-sm text-muted-foreground'>{t('closure.desc')}</p>
          <div className='space-y-2'>
            <Label htmlFor='close-reason'>{t('closure.reason')}</Label>
            <Textarea
              id='close-reason'
              value={reason}
              maxLength={2000}
              onChange={(e) => setReason(e.target.value)}
            />
          </div>
          <div className='space-y-2'>
            <Label htmlFor='close-code'>
              {t('closure.typeCode', { code })}
            </Label>
            <Input
              id='close-code'
              className='w-48'
              value={typed}
              onChange={(e) => setTyped(e.target.value)}
            />
          </div>
          <Button
            variant='destructive'
            disabled={
              saving ||
              reason.trim().length < 10 ||
              typed.trim().toLowerCase() !== code.toLowerCase()
            }
            onClick={() =>
              void run(
                () =>
                  post('/closure', {
                    reason: reason.trim(),
                    code: typed.trim(),
                  }),
                t('closure.sent')
              )
            }
          >
            {t('closure.send')}
          </Button>
        </>
      )}
    </section>
  )
}
