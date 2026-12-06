import { useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { ApiError, NetworkError } from '@/lib/api'
import { personalKey, useMe } from '@/lib/session'
import { cn } from '@/lib/utils'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { attendanceApi, type ScanResult } from './api'
import { QrScanner } from './qr-scanner'
import { keepScan, scansKey, waitingScans } from './scans'

type Shown =
  | { kind: 'ok'; scan: ScanResult }
  | { kind: 'error'; message: string }
  | { kind: 'kept' }

const GOOD = new Set(['present', 'excused', 'absent', 'in', 'out'])

/** The gate (D75): a device left open; every card shown to the camera (or typed by a card reader) counts. */
export function KioskPage() {
  const { t } = useTranslation()
  const me = useMe()
  const scope = me ? personalKey(me, '') : ''
  const client = useQueryClient()
  const [shown, setShown] = useState<Shown | null>(null)
  const [typed, setTyped] = useState('')
  const clear = useRef(0)
  const waiting = useQuery({
    queryKey: [...scansKey, scope],
    queryFn: () => waitingScans(scope),
    networkMode: 'always',
    enabled: scope !== '',
  })

  function show(next: Shown) {
    setShown(next)
    window.clearTimeout(clear.current)
    clear.current = window.setTimeout(() => setShown(null), 4000)
  }

  async function scan(code: string) {
    const scannedAt = new Date().toISOString()
    try {
      show({ kind: 'ok', scan: await attendanceApi.scan(code, scannedAt) })
    } catch (e) {
      if (e instanceof NetworkError) {
        await keepScan(scope, { code, scanned_at: scannedAt })
        await client.invalidateQueries({ queryKey: scansKey })
        show({ kind: 'kept' })
      } else {
        show({
          kind: 'error',
          message: e instanceof ApiError ? e.message : t('app.error'),
        })
      }
    }
  }

  const count = waiting.data?.length ?? 0
  const good = shown?.kind === 'ok' && GOOD.has(shown.scan.result)
  const late = shown?.kind === 'ok' && shown.scan.result === 'late'

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4'>
        <PageTitle
          title={t('attendance.kiosk.title')}
          description={t('attendance.kiosk.help')}
        />
        <div className='grid gap-4 md:grid-cols-2'>
          <QrScanner onCode={(code) => void scan(code)} />
          <div className='grid content-start gap-4'>
            <div
              role='status'
              aria-live='assertive'
              className={cn(
                'grid min-h-40 place-items-center rounded-md border p-6 text-center',
                good && 'border-emerald-600 bg-emerald-600/10',
                late && 'border-amber-500 bg-amber-400/20',
                shown?.kind === 'error' &&
                  'border-destructive bg-destructive/10'
              )}
            >
              {shown === null && (
                <p className='text-muted-foreground'>
                  {t('attendance.kiosk.ready')}
                </p>
              )}
              {shown?.kind === 'kept' && (
                <p>{t('attendance.kiosk.keptOffline')}</p>
              )}
              {shown?.kind === 'error' && (
                <p className='font-medium text-destructive'>{shown.message}</p>
              )}
              {shown?.kind === 'ok' && (
                <div className='grid gap-1'>
                  <p className='text-2xl font-bold'>{shown.scan.name}</p>
                  {shown.scan.label && (
                    <p className='text-muted-foreground'>{shown.scan.label}</p>
                  )}
                  <p className='text-lg font-semibold'>
                    {t(`attendance.kiosk.result.${shown.scan.result}`, {
                      status: shown.scan.status ?? '',
                    })}{' '}
                    · {shown.scan.time}
                  </p>
                </div>
              )}
            </div>
            <form
              className='grid gap-1'
              onSubmit={(e) => {
                e.preventDefault()
                if (typed.trim() !== '') void scan(typed.trim())
                setTyped('')
              }}
            >
              <Label htmlFor='kiosk-code'>{t('attendance.kiosk.typed')}</Label>
              <Input
                id='kiosk-code'
                value={typed}
                autoComplete='off'
                onChange={(e) => setTyped(e.target.value)}
              />
              <p className='text-xs text-muted-foreground'>
                {t('attendance.kiosk.typedHelp')}
              </p>
            </form>
            {count > 0 && (
              <p className='text-sm'>
                {t('attendance.kiosk.waiting', { count })}
              </p>
            )}
          </div>
        </div>
      </Main>
    </>
  )
}
