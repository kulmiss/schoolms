import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, get, post } from '@/lib/api'
import { sessionQuery, useMe } from '@/lib/session'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  InputOTP,
  InputOTPGroup,
  InputOTPSlot,
} from '@/components/ui/input-otp'
import { Label } from '@/components/ui/label'
import { Separator } from '@/components/ui/separator'
import { PasswordInput } from '@/components/password-input'
import { ContentSection } from '../components/content-section'

interface LoginEvent {
  method: string
  result: string
  ip_address: string | null
  at: string
}

export function SettingsSecurity() {
  const { t, i18n } = useTranslation()
  const me = useMe()
  const client = useQueryClient()
  const enabled = me?.user.two_factor_enabled ?? false
  const [setup, setSetup] = useState<{ secret: string; qr_svg: string } | null>(
    null
  )
  const [codes, setCodes] = useState<string[] | null>(null)
  const [code, setCode] = useState('')
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)
  const history = useQuery({
    queryKey: ['login-history'],
    queryFn: () => get<{ data: LoginEvent[] }>('/auth/login-history'),
  })

  async function run(action: () => Promise<void>) {
    setBusy(true)
    try {
      await action()
    } catch (e) {
      toast.error(
        e instanceof ApiError
          ? (Object.values(e.errors)[0]?.[0] ?? e.message)
          : t('app.error')
      )
    } finally {
      setBusy(false)
    }
  }

  const refreshMe = () =>
    client.invalidateQueries({ queryKey: sessionQuery.queryKey })

  return (
    <ContentSection
      title={t('settings.mySecurityTitle')}
      desc={t('settings.mySecurityDesc')}
    >
      <div className='space-y-8'>
        <section className='space-y-4' aria-labelledby='two-factor-title'>
          <h2
            id='two-factor-title'
            className='flex items-center gap-2 font-medium'
          >
            {t('security.twoFactor')}
            <Badge variant={enabled ? 'secondary' : 'outline'}>
              {enabled ? t('security.twoFactorOn') : t('security.twoFactorOff')}
            </Badge>
          </h2>

          {codes && (
            <div role='status' className='space-y-2 rounded-lg border p-4'>
              <p className='font-medium'>{t('security.recoveryTitle')}</p>
              <p className='text-sm text-muted-foreground'>
                {t('security.recoveryHelp')}
              </p>
              <ul className='grid grid-cols-2 gap-1 font-mono text-sm'>
                {codes.map((c) => (
                  <li key={c}>{c}</li>
                ))}
              </ul>
            </div>
          )}

          {!enabled && !setup && (
            <Button
              disabled={busy}
              onClick={() =>
                void run(async () =>
                  setSetup(
                    await post<{ secret: string; qr_svg: string }>(
                      '/auth/two-factor'
                    )
                  )
                )
              }
            >
              {t('security.turnOn')}
            </Button>
          )}

          {setup && (
            <form
              className='space-y-3'
              onSubmit={(e) => {
                e.preventDefault()
                void run(async () => {
                  setCodes(
                    (
                      await post<{ recovery_codes: string[] }>(
                        '/auth/two-factor/confirm',
                        { code }
                      )
                    ).recovery_codes
                  )
                  setSetup(null)
                  setCode('')
                  await refreshMe()
                })
              }}
            >
              <p className='text-sm'>{t('security.scan')}</p>
              <img
                className='size-44 rounded-md bg-white p-2'
                alt={t('security.scan')}
                src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(setup.qr_svg)}`}
              />
              <code className='block text-xs break-all'>{setup.secret}</code>
              <InputOTP
                maxLength={6}
                value={code}
                onChange={setCode}
                aria-label={t('auth.code')}
              >
                <InputOTPGroup>
                  {[0, 1, 2, 3, 4, 5].map((i) => (
                    <InputOTPSlot key={i} index={i} />
                  ))}
                </InputOTPGroup>
              </InputOTP>
              <Button type='submit' disabled={busy || code.length < 6}>
                {t('auth.verify')}
              </Button>
            </form>
          )}

          {enabled && (
            <form
              className='grid max-w-sm gap-2'
              onSubmit={(e) => {
                e.preventDefault()
                void run(async () => {
                  await del('/auth/two-factor', { password })
                  setPassword('')
                  await refreshMe()
                })
              }}
            >
              <Label htmlFor='disable-password'>{t('auth.password')}</Label>
              <PasswordInput
                id='disable-password'
                autoComplete='current-password'
                value={password}
                onChange={(e) => setPassword(e.target.value)}
              />
              <Button
                type='submit'
                variant='destructive'
                disabled={busy || password === ''}
              >
                {t('security.turnOff')}
              </Button>
            </form>
          )}
        </section>

        <Separator />

        <section className='space-y-2'>
          <h2 className='font-medium'>{t('auth.signOutEverywhere')}</h2>
          <p className='text-sm text-muted-foreground'>
            {t('security.signOutAllHelp')}
          </p>
          <Button
            variant='outline'
            disabled={busy}
            onClick={() =>
              void run(async () => {
                await post('/auth/logout-everywhere')
                toast.success(t('app.saved'))
                await client.invalidateQueries({ queryKey: ['login-history'] })
              })
            }
          >
            {t('auth.signOutEverywhere')}
          </Button>
        </section>

        <Separator />

        <section className='space-y-2'>
          <h2 className='font-medium'>{t('security.history')}</h2>
          <ul className='divide-y text-sm'>
            {history.data?.data.map((event, index) => (
              <li
                key={`${event.at}-${index}`}
                className='flex flex-wrap justify-between gap-2 py-2'
              >
                <span>
                  {t(`security.methods.${event.method}`, {
                    defaultValue: event.method,
                  })}{' '}
                  ·{' '}
                  {t(`security.results.${event.result}`, {
                    defaultValue: event.result,
                  })}
                </span>
                <span className='text-muted-foreground'>
                  {new Date(event.at).toLocaleString(i18n.language)} ·{' '}
                  {event.ip_address}
                </span>
              </li>
            ))}
          </ul>
        </section>
      </div>
    </ContentSection>
  )
}
