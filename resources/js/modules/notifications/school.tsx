import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Switch } from '@/components/ui/switch'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { ContentSection } from '@/features/settings/components/content-section'
import { type SchoolNotifications, notificationsApi } from './api'

const SWITCHES = ['push', 'email', 'sms', 'whatsapp'] as const

/** How the school sends: channels on/off, SMS credits, its own Twilio account (owner). */
export function SchoolNotificationSettings() {
  const { t } = useTranslation()
  const client = useQueryClient()
  const school = useQuery({
    queryKey: ['notifications', 'school'],
    queryFn: notificationsApi.school,
  })
  const [busy, setBusy] = useState(false)
  const data = school.data

  async function toggle(key: (typeof SWITCHES)[number], value: boolean) {
    if (!data) return
    setBusy(true)
    try {
      client.setQueryData(
        ['notifications', 'school'],
        await notificationsApi.saveSchool({ ...data.channels, [key]: value })
      )
      void client.invalidateQueries({
        queryKey: ['notifications', 'preferences'],
      })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <ContentSection
      title={t('notifications.school.title')}
      desc={t('notifications.school.description')}
    >
      {data ? (
        <div className='grid gap-6'>
          <section className='grid gap-3'>
            {SWITCHES.map((key) => (
              <div key={key} className='flex items-center gap-3'>
                <Switch
                  id={`channel-${key}`}
                  checked={data.channels[key]}
                  disabled={busy}
                  onCheckedChange={(v) => void toggle(key, v)}
                />
                <Label htmlFor={`channel-${key}`}>
                  {t(`notifications.channels.${key}`)}
                </Label>
              </div>
            ))}
            <p className='text-xs text-muted-foreground'>
              {t('notifications.school.channelsHelp')}
            </p>
          </section>
          <section className='grid gap-2'>
            <h4 className='font-medium'>{t('notifications.school.credits')}</h4>
            <p className='text-sm'>
              {data.provider
                ? t('notifications.school.ownAccount')
                : t('notifications.school.balance', { count: data.credits })}
            </p>
            {!data.provider && (
              <p className='text-xs text-muted-foreground'>
                {t('notifications.school.creditsHelp')}
              </p>
            )}
          </section>
          <Provider data={data} />
        </div>
      ) : (
        <p className='text-sm text-muted-foreground'>{t('app.loading')}</p>
      )}
    </ContentSection>
  )
}

function Provider({ data }: { data: SchoolNotifications }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [sid, setSid] = useState(data.provider?.account_sid ?? '')
  const [token, setToken] = useState('')
  const [sms, setSms] = useState(data.provider?.sms_from ?? '')
  const [whatsapp, setWhatsapp] = useState(data.provider?.whatsapp_from ?? '')
  const [error, setError] = useState<string | undefined>()
  const [busy, setBusy] = useState(false)
  const [removing, setRemoving] = useState(false)

  async function run(call: () => Promise<SchoolNotifications>) {
    setBusy(true)
    try {
      client.setQueryData(['notifications', 'school'], await call())
      setError(undefined)
      setToken('')
      toast.success(t('notifications.school.saved'))
    } catch (e) {
      setError(
        e instanceof ApiError
          ? (Object.values(e.errors)[0]?.[0] ?? e.message)
          : t('app.error')
      )
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className='grid gap-3'>
      <h4 className='font-medium'>{t('notifications.school.provider')}</h4>
      <p className='text-xs text-muted-foreground'>
        {t('notifications.school.providerHelp')}
      </p>
      {data.can_edit_provider ? (
        <form
          className='grid gap-3'
          onSubmit={(e) => {
            e.preventDefault()
            void run(() =>
              notificationsApi.saveProvider({
                account_sid: sid.trim(),
                auth_token: token,
                sms_from: sms.trim(),
                whatsapp_from: whatsapp.trim(),
              })
            )
          }}
        >
          <div className='grid gap-1'>
            <Label htmlFor='twilio-sid'>{t('notifications.school.sid')}</Label>
            <Input
              id='twilio-sid'
              value={sid}
              maxLength={34}
              autoComplete='off'
              onChange={(e) => setSid(e.target.value)}
            />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='twilio-token'>
              {t('notifications.school.token')}
            </Label>
            <Input
              id='twilio-token'
              type='password'
              value={token}
              maxLength={64}
              autoComplete='new-password'
              placeholder={
                data.provider ? t('notifications.school.tokenKept') : ''
              }
              onChange={(e) => setToken(e.target.value)}
            />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='twilio-sms'>
              {t('notifications.school.smsFrom')}
            </Label>
            <Input
              id='twilio-sms'
              value={sms}
              maxLength={32}
              placeholder='+254712345678'
              onChange={(e) => setSms(e.target.value)}
            />
          </div>
          <div className='grid gap-1'>
            <Label htmlFor='twilio-whatsapp'>
              {t('notifications.school.whatsappFrom')}
            </Label>
            <Input
              id='twilio-whatsapp'
              value={whatsapp}
              maxLength={32}
              placeholder='+254712345678'
              onChange={(e) => setWhatsapp(e.target.value)}
            />
          </div>
          {error && (
            <p className='text-sm text-destructive' role='alert'>
              {error}
            </p>
          )}
          <div className='flex gap-2'>
            <Button type='submit' disabled={busy}>
              {t('notifications.school.saveProvider')}
            </Button>
            {data.provider && (
              <Button
                type='button'
                variant='outline'
                disabled={busy}
                onClick={() => setRemoving(true)}
              >
                {t('notifications.school.removeProvider')}
              </Button>
            )}
          </div>
          <ConfirmDialog
            open={removing}
            onOpenChange={setRemoving}
            title={t('notifications.school.removeProvider')}
            desc={t('notifications.school.removeHelp')}
            confirmText={t('notifications.school.removeProvider')}
            destructive
            isLoading={busy}
            handleConfirm={() => {
              setRemoving(false)
              void run(notificationsApi.removeProvider)
            }}
          />
        </form>
      ) : (
        <p className='text-sm'>
          {data.provider
            ? t('notifications.school.providerShown', {
                sid: data.provider.account_sid,
              })
            : t('notifications.school.ownerOnly')}
        </p>
      )}
    </section>
  )
}
