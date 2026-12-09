import { useQuery, useQueryClient } from '@tanstack/react-query'
import { CloudUpload } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { runSyncs } from '@/lib/background-sync'
import { personalKey, useMe } from '@/lib/session'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { outboxKey, pendingSaves } from './outbox'

/** How many lists wait on this phone, and a button to send them now. */
export function OutboxNotice() {
  const { t } = useTranslation()
  const me = useMe()
  const scope = me ? personalKey(me, '') : ''
  const client = useQueryClient()
  const outbox = useQuery({
    // Reads the phone's copy when offline, so it must run without internet too.
    networkMode: 'always',
    queryKey: [...outboxKey, scope],
    queryFn: () => pendingSaves(scope),
    enabled: scope !== '',
  })
  const items = outbox.data ?? []
  const waiting = items.filter((i) => i.error === null).length
  const failed = items.length - waiting

  if (items.length === 0) return null

  return (
    <Alert variant={failed > 0 ? 'destructive' : 'default'}>
      <CloudUpload />
      <AlertDescription className='flex flex-wrap items-center justify-between gap-2'>
        <span>
          {waiting > 0 && t('attendance.offline.count', { count: waiting })}{' '}
          {failed > 0 && t('attendance.offline.failed', { count: failed })}
        </span>
        {waiting > 0 && (
          <Button
            variant='outline'
            size='sm'
            onClick={() => void runSyncs(client)}
          >
            {t('attendance.offline.sendNow')}
          </Button>
        )}
      </AlertDescription>
    </Alert>
  )
}
