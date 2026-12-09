import { useState } from 'react'
import { useNavigate } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { ApiError, post } from '@/lib/api'
import { useSessionActions } from '@/lib/session'
import type { Me } from '@/lib/types'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import {
  InputOTP,
  InputOTPGroup,
  InputOTPSeparator,
  InputOTPSlot,
} from '@/components/ui/input-otp'
import { Label } from '@/components/ui/label'
import { AuthLayout } from '../auth-layout'

/** shadcn-admin OTP page: 6-digit code from the authenticator app, or a recovery code. */
export function TwoFactor() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { setMe } = useSessionActions()
  const [recovery, setRecovery] = useState(false)
  const [value, setValue] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  async function submit(code: string) {
    setBusy(true)
    setError(null)
    try {
      setMe(
        await post<Me>(
          '/auth/two-factor-challenge',
          recovery ? { recovery_code: code } : { code }
        )
      )
      await navigate({ to: '/', replace: true })
    } catch (e) {
      setError(
        e instanceof ApiError
          ? (e.firstError('code') ?? e.firstError('recovery_code') ?? e.message)
          : t('app.error')
      )
    } finally {
      setBusy(false)
    }
  }

  return (
    <AuthLayout>
      <Card className='gap-4'>
        <CardHeader>
          <CardTitle className='text-lg tracking-tight'>
            <h1>{t('auth.twoFactorTitle')}</h1>
          </CardTitle>
          <CardDescription>
            {recovery ? t('auth.recoveryCode') : t('auth.twoFactorHelp')}
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form
            className='grid gap-4'
            onSubmit={(e) => {
              e.preventDefault()
              void submit(value)
            }}
          >
            {error && (
              <Alert variant='destructive' role='alert'>
                <AlertDescription>{error}</AlertDescription>
              </Alert>
            )}
            {recovery ? (
              <div className='grid gap-2'>
                <Label htmlFor='recovery'>{t('auth.recoveryCode')}</Label>
                <Input
                  id='recovery'
                  autoComplete='one-time-code'
                  value={value}
                  onChange={(e) => setValue(e.target.value)}
                />
              </div>
            ) : (
              <InputOTP
                maxLength={6}
                value={value}
                onChange={setValue}
                aria-label={t('auth.code')}
                containerClassName='justify-between sm:[&>[data-slot="input-otp-group"]>div]:w-12'
                onComplete={(code: string) => void submit(code)}
              >
                <InputOTPGroup>
                  <InputOTPSlot index={0} />
                  <InputOTPSlot index={1} />
                  <InputOTPSlot index={2} />
                </InputOTPGroup>
                <InputOTPSeparator />
                <InputOTPGroup>
                  <InputOTPSlot index={3} />
                  <InputOTPSlot index={4} />
                  <InputOTPSlot index={5} />
                </InputOTPGroup>
              </InputOTP>
            )}
            <Button
              disabled={busy || (!recovery && value.length < 6)}
              type='submit'
            >
              {t('auth.verify')}
            </Button>
            <Button
              type='button'
              variant='link'
              onClick={() => {
                setRecovery(!recovery)
                setValue('')
                setError(null)
              }}
            >
              {recovery ? t('auth.code') : t('auth.useRecovery')}
            </Button>
          </form>
        </CardContent>
      </Card>
    </AuthLayout>
  )
}
